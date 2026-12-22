<?php

namespace App\Services;

use App\Models\{DocumentTemplate, FeeType, Invoice, Owners, Property, Room, Unit, User};
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Auto-generates owner invoices for active properties, units and rooms from the
 * management account's "owner_billing_config" rules. The place is billed and the
 * payer is its owner (a room without its own owner is billed to the unit owner).
 */
class OwnerBillingService
{
    public const SETTING_KEY = 'owner_billing_config';
    public const MAX_RULES = 20;
    public const LAST_DAY = 'last';

    /** Which month the invoice is for, counted from the day it is generated. */
    public const BILL_FOR = ['current', 'next'];

    /** Rule target => model. Order is also the generation order. */
    public const TARGETS = ['property' => Property::class, 'unit' => Unit::class, 'room' => Room::class];

    public function __construct(
        private SettingService $settings,
        private DocumentSequenceService $sequences,
        private LeaseManagementResolver $management,
    ) {}

    /** Validation rules for the settings form, scoped to this account's fee types. */
    public static function validationRules(string $accountId): array
    {
        return [
            self::SETTING_KEY => ['required', 'array:rules'],
            self::SETTING_KEY.'.rules' => ['nullable', 'array', 'max:'.self::MAX_RULES, self::rejectOverlaps(...)],
            self::SETTING_KEY.'.rules.*' => ['array:targets,fee_type_id,amount,property_prices,billing_day,bill_for'],
            self::SETTING_KEY.'.rules.*.targets' => ['required', 'array', 'min:1'],
            self::SETTING_KEY.'.rules.*.targets.*' => ['required', Rule::in(array_keys(self::TARGETS))],
            self::SETTING_KEY.'.rules.*.fee_type_id' => ['required', 'string',
                Rule::exists('fee_types', 'id')->where('is_active', true)
                    ->where(fn ($query) => $query->where('is_system', true)->orWhere('user_id', $accountId))],
            self::SETTING_KEY.'.rules.*.amount' => ['required', 'numeric', 'min:0.01', 'max:9999999.99', 'decimal:0,2'],
            self::SETTING_KEY.'.rules.*.property_prices' => ['nullable', 'array'],
            self::SETTING_KEY.'.rules.*.property_prices.*' => ['array:property_id,amount'],
            self::SETTING_KEY.'.rules.*.property_prices.*.property_id' => ['required', 'string',
                Rule::in(self::pricedProperties($accountId)->pluck('id')->all())],
            self::SETTING_KEY.'.rules.*.property_prices.*.amount' => ['required', 'numeric', 'min:0.01', 'max:9999999.99', 'decimal:0,2'],
            self::SETTING_KEY.'.rules.*.billing_day' => ['required', Rule::in([...range(1, 28), self::LAST_DAY])],
            self::SETTING_KEY.'.rules.*.bill_for' => ['nullable', Rule::in(self::BILL_FOR)],
        ];
    }

    /** Readable field names for validation messages. */
    public static function validationAttributes(): array
    {
        $rule = self::SETTING_KEY.'.rules.*.';
        return [
            $rule.'targets' => 'generate for', $rule.'targets.*' => 'generate for', $rule.'fee_type_id' => 'fee type',
            $rule.'amount' => 'price', $rule.'property_prices' => 'property prices',
            $rule.'property_prices.*.property_id' => 'property', $rule.'property_prices.*.amount' => 'property price',
            $rule.'billing_day' => 'generate on', $rule.'bill_for' => 'invoice for',
        ];
    }

    /** One charge per place kind and fee type, and one price per property, so no price is ever ambiguous. */
    private static function rejectOverlaps(string $attribute, mixed $rules, \Closure $fail): void
    {
        $seen = [];
        foreach (is_array($rules) ? $rules : [] as $rule) {
            if (!is_array($rule)) continue;
            foreach (is_array($rule['targets'] ?? null) ? $rule['targets'] : [] as $target) {
                $key = json_encode([$target, $rule['fee_type_id'] ?? null]);
                if (isset($seen[$key])) {
                    $fail(__('The same fee type can only be charged once for each kind of place. Use Property Prices to charge some properties a different price.'));
                    return;
                }
                $seen[$key] = true;
            }
            $prices = is_array($rule['property_prices'] ?? null) ? array_filter($rule['property_prices'], 'is_array') : [];
            $ids = array_column($prices, 'property_id');
            if (count($ids) !== count(array_unique($ids, SORT_REGULAR))) {
                $fail(__('A property can only have one price in each charge.'));
                return;
            }
        }
    }

    /** Properties an account can set its own price for: the ones whose property, units or rooms it may bill. */
    public static function pricedProperties(string $accountId): \Illuminate\Support\Collection
    {
        [$properties, $units] = self::managedPlaces($accountId);
        return Property::query()->where(fn ($q) => $q->whereIn('id', $properties)
            ->orWhereIn('id', Unit::query()->whereIn('id', $units)->select('property_id')))
            ->orderBy('name')->get();
    }

    /** Store amounts in cents and keep only the known keys. */
    public static function normalizeRules(array $rules): array
    {
        return array_values(array_map(fn (array $rule) => [
            'targets' => array_values(array_intersect(array_keys(self::TARGETS), $rule['targets'] ?? [])),
            'fee_type_id' => (string) $rule['fee_type_id'],
            'amount' => (int) round(((float) $rule['amount']) * 100),
            // property ID => cents; every other property pays the amount above.
            'property_prices' => collect($rule['property_prices'] ?? [])->mapWithKeys(fn ($price) => [
                (string) $price['property_id'] => (int) round(((float) $price['amount']) * 100),
            ])->all(),
            'billing_day' => $rule['billing_day'] === self::LAST_DAY ? self::LAST_DAY : (int) $rule['billing_day'],
            'bill_for' => $rule['bill_for'] ?? 'current',
        ], $rules));
    }

    /** Accounts that saved at least one rule; the default setting has none. */
    public function accountsWithRules(): Builder
    {
        return User::whereIn('role', [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN])
            ->whereIn('id', DB::table('settings')->where('key', self::SETTING_KEY)->select('user_id'));
    }

    /**
     * Generate today's owner invoices for one management account.
     * Each place gets one invoice per billed month holding every due rule.
     */
    public function generate(User $manager, ?Carbon $date = null, bool $dryRun = false): int
    {
        $date = ($date ?? Carbon::today(config('app.timezone')))->copy()->startOfDay();
        $config = $this->settings->getEffectiveSettings($manager->fresh());
        $rules = $this->dueRules($config, $manager, $date);
        if (!$rules) return 0;

        $count = 0;
        foreach (self::TARGETS as $target => $class) {
            $targetRules = array_values(array_filter($rules, fn ($rule) => in_array($target, $rule['targets'], true)));
            if (!$targetRules) continue;

            // Rules due today may bill different months; each month gets its own invoice.
            $byMonth = collect($targetRules)->groupBy(fn ($rule) => $this->periodFor($rule, $date)->toDateString())->map->all()->all();

            $this->candidates($class, $manager)->chunkById(100, function ($places) use ($manager, $byMonth, $config, $date, $dryRun, &$count) {
                foreach ($places as $place) {
                    // The lease rule decides which account manages a place; never bill for another account.
                    if ($this->management->resolveLeasable($place)?->id !== $manager->id) continue;
                    foreach ($byMonth as $period => $monthRules) {
                        $count += $this->billPlace($manager, $place, $monthRules, $config, $date, Carbon::parse($period, $date->timezone), $dryRun);
                    }
                }
            });
        }
        return $count;
    }

    public function payerFor(Property|Unit|Room $place): ?User
    {
        return $place instanceof Room ? ($place->owner ?? $place->unit?->owner) : $place->owner;
    }

    /** This month's invoice keeps the billing date as its period; next month's starts on the 1st. */
    private function periodFor(array $rule, Carbon $date): Carbon
    {
        return ($rule['bill_for'] ?? 'current') === 'next' ? $date->copy()->startOfMonth()->addMonth() : $date->copy();
    }

    private function isDue(array $rule, Carbon $date): bool
    {
        $day = $rule['billing_day'] ?? 0;
        return $day === self::LAST_DAY ? $date->isLastOfMonth() : (int) $day === $date->day;
    }

    /** The price of the place's property when it has its own, otherwise the rule's price. */
    private function amountFor(array $rule, Model $place): int
    {
        $propertyId = match (true) {
            $place instanceof Property => $place->id,
            $place instanceof Unit => $place->property_id,
            $place instanceof Room => $place->unit?->property_id,
        };
        return (int) ($rule['property_prices'][$propertyId ?? ''] ?? $rule['amount']);
    }

    private function dueRules(array $config, User $manager, Carbon $date): array
    {
        if (!filter_var(data_get($config, self::SETTING_KEY.'.is_active', true), FILTER_VALIDATE_BOOLEAN)) return [];

        $rules = array_values(array_filter((array) data_get($config, self::SETTING_KEY.'.value.rules', []),
            fn ($rule) => is_array($rule) && $this->isDue($rule, $date)
                && (int) ($rule['amount'] ?? 0) > 0 && !empty($rule['targets'])));
        if (!$rules) return [];

        // Skip rules whose fee type was disabled or removed since the rule was saved.
        $fees = FeeType::whereIn('id', array_column($rules, 'fee_type_id'))->get()->keyBy('id');
        return array_values(array_filter(array_map(function ($rule) use ($fees, $manager, $config) {
            $fee = $fees->get($rule['fee_type_id']);
            if (!$fee || !$fee->is_active || (!$fee->is_system && $fee->user_id !== $manager->id)
                || !$this->settings->isFeeTypeActive($fee, $config)) return null;
            return $rule + ['fee' => $fee];
        }, $rules)));
    }

    /** Property and unit ID queries linked to this account by creator, owner or the owner's agent. */
    private static function managedPlaces(string $managerId): array
    {
        $ownerIds = Owners::where('agent_id', $managerId)->select('user_id');
        $properties = Property::query()->where(fn ($q) => $q->where('created_by', $managerId)
            ->orWhere('owner_id', $managerId)->orWhereIn('owner_id', $ownerIds))->select('id');
        $units = Unit::query()->where(fn ($q) => $q->where('created_by', $managerId)
            ->orWhere('owner_id', $managerId)->orWhereIn('owner_id', $ownerIds)
            ->orWhereIn('property_id', $properties))->select('id');
        return [$properties, $units];
    }

    /** Active places this account may manage; resolveLeasable() makes the final decision. */
    private function candidates(string $class, User $manager): Builder
    {
        [$properties, $units] = self::managedPlaces($manager->id);

        $query = match ($class) {
            Property::class => Property::query()->whereIn('id', $properties)->whereNotNull('owner_id'),
            Unit::class => Unit::query()->whereIn('id', $units)->whereNotNull('owner_id'),
            Room::class => Room::query()->whereIn('unit_id', $units)
                ->where(fn ($q) => $q->whereNotNull('owner_id')->orWhereHas('unit', fn ($unit) => $unit->whereNotNull('owner_id'))),
        };
        return $query->forActiveHierarchy()->with($class === Room::class ? ['owner', 'unit.owner', 'unit.property'] : ['owner']);
    }

    private function billPlace(User $manager, Model $place, array $rules, array $config, Carbon $date, Carbon $period, bool $dryRun): int
    {
        $payer = $this->payerFor($place);
        if (!$payer) return 0;
        $pending = $this->unbilledRules($place, $rules, $period);
        if (!$pending || $dryRun) return $pending ? 1 : 0;

        return DB::transaction(function () use ($manager, $place, $payer, $rules, $config, $date, $period) {
            // Serialize with other generators and number allocation for this account.
            User::whereKey($manager->id)->lockForUpdate()->firstOrFail();
            $pending = $this->unbilledRules($place, $rules, $period);
            if (!$pending) return 0;

            $this->createInvoice($manager, $place, $payer, array_map(fn ($rule) => [
                'fee_type_id' => $rule['fee_type_id'], 'description' => $rule['fee']->name, 'amount' => $this->amountFor($rule, $place),
            ], $pending), Invoice::TYPE_OWNER_CHARGE, $date, 'Owner charges for '.$this->placeLabel($place).' ('.$period->format('m/Y').')', $config, period: $period);
            return 1;
        });
    }

    /**
     * Creates one owner invoice for a place, billed to its owner, then lets the owner's wallet pay it.
     * Shared by the owner auto invoices and maintenance jobs paid by the owner. Call inside a transaction.
     *
     * The due date counts from $date; $period is the billed month when it is not the month of $date.
     *
     * @param array<int, array{fee_type_id: string, description: string, amount: int}> $items amounts in cents
     */
    public function createInvoice(User $manager, Model $place, User $payer, array $items, string $type, Carbon $date, string $remarks, ?array $config = null, array $extra = [], ?Carbon $period = null): Invoice
    {
        $config ??= $this->settings->getEffectiveSettings($manager);
        $template = DocumentTemplate::where('category', 'invoice')->where('status', 'active')
            ->where(fn ($q) => $q->where('user_id', $manager->id)->orWhereNull('user_id'))
            ->orderByRaw('user_id IS NULL')->first();
        $total = array_sum(array_column($items, 'amount'));
        $invoice = Invoice::create([
            'context' => Invoice::CONTEXT_OWNER,
            'billable_type' => $place->getMorphClass(), 'billable_id' => $place->getKey(),
            'lease_id' => null, 'user_id' => $payer->id,
            'billed_to' => $this->billedTo($place, $payer, $this->placeLabel($place)),
            'document_template_id' => $template?->id,
            'invoice_no' => $this->sequences->generateInvoiceNumber($manager),
            'type' => $type, 'period' => ($period ?? $date)->toDateString(),
            'due_date' => $date->copy()->addDays(SettingService::dueDateDays($config))->toDateString(),
            'total_amount' => $total, 'amount_paid' => 0, 'amount_balance' => $total,
            'status' => Invoice::STATUS_UNPAID,
            'remarks' => $remarks,
        ]);
        if ($extra) $invoice->forceFill($extra)->save();
        foreach ($items as $item) $invoice->items()->create($item);
        app(InvoiceService::class)->applyWalletToNewInvoice($invoice, $manager);

        return $invoice;
    }

    /**
     * Duplicate guard: one auto invoice per place, fee type and billed month, so changing the
     * billing day never bills a month twice. A voided or deleted invoice still counts.
     */
    private function unbilledRules(Model $place, array $rules, Carbon $period): array
    {
        $billed = DB::table('invoices as i')->join('invoice_items as item', 'item.invoice_id', '=', 'i.id')
            ->where('i.context', Invoice::CONTEXT_OWNER)
            ->where('i.billable_type', $place->getMorphClass())->where('i.billable_id', $place->getKey())
            ->where('i.type', Invoice::TYPE_OWNER_CHARGE)
            ->where('i.period', '>=', $period->copy()->startOfMonth()->toDateString())
            ->where('i.period', '<', $period->copy()->startOfMonth()->addMonth()->toDateString())
            ->pluck('item.fee_type_id')->all();
        return array_values(array_filter($rules, fn ($rule) => !in_array($rule['fee_type_id'], $billed, true)));
    }

    public function billedTo(Model $place, User $payer, string $label): array
    {
        $owner = Owners::where('user_id', $payer->id)->first();
        $place->loadMissing('owners');
        return [
            'name' => $payer->name, 'email' => $payer->email,
            'phone' => $owner?->phone ?? $payer->phone ?? null,
            'company_name' => $owner?->company_name,
            'address' => $owner?->full_address ?: null,
            'co_owners' => $place->owners->where('id', '!=', $payer->id)->pluck('name')->values()->all(),
            'place' => $label,
        ];
    }

    public function placeLabel(Model $place): string
    {
        return match (true) {
            $place instanceof Property => 'Property '.$place->display_name,
            $place instanceof Unit => 'Unit '.$place->display_name,
            $place instanceof Room => 'Room '.$place->display_name.($place->unit ? ' ('.$place->unit->display_name.')' : ''),
        };
    }
}
