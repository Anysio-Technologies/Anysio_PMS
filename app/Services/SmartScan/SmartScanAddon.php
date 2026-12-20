<?php

namespace App\Services\SmartScan;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Setting;
use App\Models\SubscriptionAddon;
use App\Models\User;
use App\Models\UserManagement;
use App\Services\DocumentSequenceService;
use App\Services\Hub\HubMode;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Buying Smart Scan on top of a package, all inside PMS.
 *
 * - The account admin confirms; one subscription invoice is made. Smart Scan switches on when it is paid.
 * - On a monthly package it bills with the package: the first invoice covers the days left until the
 *   package renews, then every renewal invoice has two lines, the package and Smart Scan.
 * - On any other package (yearly, free, commission) it has its own monthly invoice.
 * - Turning it off keeps it on until the paid period ends and leaves it off the next invoice.
 * The monthly price is set by the Anysio super admin and kept on each add-on when it is bought.
 */
class SmartScanAddon
{
    public const SETTING = 'smart_scan_addon';

    /** Days a Smart Scan invoice stays payable, as for a new package invoice. */
    private const DUE_DAYS = 7;

    // ---------------------------------------------------------------- price

    /** Monthly price in sen set by the super admin, or null while not set (nobody can buy yet). */
    public function price(): ?int
    {
        $admin = $this->systemAdmin();
        $value = $admin ? Setting::where('user_id', $admin->id)->where('key', self::SETTING)->value('value') : null;
        $price = is_array($value) ? ($value['monthly_price'] ?? null) : null;

        return is_numeric($price) && (int) $price > 0 ? (int) $price : null;
    }

    public function savePrice(int $sen): void
    {
        Setting::updateOrCreate(
            ['user_id' => $this->systemAdminOrFail()->id, 'key' => self::SETTING],
            ['value' => ['monthly_price' => $sen], 'is_active' => true],
        );
    }

    // ---------------------------------------------------------------- reading

    public function addonFor(?UserManagement $management): ?SubscriptionAddon
    {
        return $management && self::installed()
            ? SubscriptionAddon::where('user_management_id', $management->id)->where('addon', SubscriptionAddon::SMART_SCAN)->first()
            : null;
    }

    /** True while the account has a paid-up Smart Scan add-on. */
    public static function onFor(User $manager): bool
    {
        if (!self::installed()) {
            return false;
        }

        return SubscriptionAddon::where('addon', SubscriptionAddon::SMART_SCAN)
            ->whereIn('status', [SubscriptionAddon::STATUS_ACTIVE, SubscriptionAddon::STATUS_CANCELLING])
            ->whereDate('ends_on', '>', today())
            ->whereHas('management', fn ($q) => $q->where('user_id', $manager->id))
            ->exists();
    }

    /** The open invoice that pays for this add-on, if any. */
    public function openInvoice(SubscriptionAddon $addon): ?Invoice
    {
        return Invoice::whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIAL, Invoice::STATUS_OVERDUE])
            ->where('context', Invoice::CONTEXT_SUBSCRIPTION)
            ->whereHas('items', fn ($q) => $q->where('subscription_addon_id', $addon->id))
            ->latest()->first();
    }

    /**
     * Why $actor cannot buy Smart Scan for $account, or null when they can.
     * Only the account admin buys; staff are told to ask them.
     */
    public function blocker(User $actor, User $account, ?UserManagement $management): ?string
    {
        if (!self::installed()) {
            return __('Smart Scan is not on sale yet. Ask Anysio to turn it on for your account.');
        }
        if ($actor->id !== $account->id || !in_array($account->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN], true)) {
            return __('Ask your account owner to add Smart Scan.');
        }
        if ($management?->smart_scan) {
            return __('Smart Scan is already on for your account.');
        }
        if (!$management || $management->subscription_status !== 'active'
            || ($management->end_date !== null && $management->end_date->lte(today()))) {
            return __('Renew your package first, then add Smart Scan.');
        }
        if ($this->price() === null) {
            return __('Smart Scan is not on sale yet. Ask Anysio to turn it on for your account.');
        }

        return null;
    }

    /**
     * What the Smart Scan advert offers $actor right now:
     * on (already has it), pay (invoice waiting), buy (quote ready), or blocked (message only).
     *
     * @return array{state: string, message: ?string, quote: ?array, invoice: ?Invoice, package_name: ?string}
     */
    public function offer(User $actor, User $account): array
    {
        $management = UserManagement::with('package')->where('user_id', $account->id)->first();
        $result = ['state' => 'blocked', 'message' => null, 'quote' => null, 'invoice' => null, 'package_name' => $management?->package?->name];
        $addon = $this->addonFor($management);
        if ($management?->smart_scan || $addon?->isOn()) {
            return ['state' => 'on'] + $result;
        }
        $result['message'] = $this->blocker($actor, $account, $management);
        $invoice = $addon ? $this->openInvoice($addon) : null;
        if ($invoice && $result['message'] === null) {
            return ['state' => 'pay', 'invoice' => $invoice] + $result;
        }
        if ($result['message'] === null) {
            return ['state' => 'buy', 'quote' => $this->quote($management)] + $result;
        }

        return $result;
    }

    /**
     * What buying now costs: today's amount and the period it pays, the monthly price and the new monthly total.
     *
     * @return array{with_package: bool, today: int, from: CarbonInterface, until: CarbonInterface, days: int, period_days: int, monthly_price: int, package_price: int, monthly_total: int}
     */
    public function quote(UserManagement $management): array
    {
        $price = $this->price() ?? 0;
        $package = $management->package;
        $packagePrice = (int) ($package?->price ?? 0);
        $from = today();

        if ($this->billsWithPackage($management)) {
            $until = $management->end_date->copy()->startOfDay();
            $periodDays = (int) $until->copy()->subMonthNoOverflow()->diffInDays($until);
            $days = (int) $from->diffInDays($until);

            return [
                'with_package' => true, 'today' => $this->partMonth($price, $days, $periodDays),
                'from' => $from, 'until' => $until, 'days' => $days, 'period_days' => $periodDays,
                'monthly_price' => $price, 'package_price' => $packagePrice, 'monthly_total' => $packagePrice + $price,
            ];
        }

        $until = $from->copy()->addMonthNoOverflow();
        $days = (int) $from->diffInDays($until);

        return [
            'with_package' => false, 'today' => $price, 'from' => $from, 'until' => $until, 'days' => $days,
            'period_days' => $days, 'monthly_price' => $price, 'package_price' => $packagePrice, 'monthly_total' => $price,
        ];
    }

    /**
     * Smart Scan for part of a package month: the monthly price for the days left, rounded to the nearest sen.
     * A whole month or more is the full price.
     */
    public function partMonth(int $monthlyPrice, int $days, int $periodDays): int
    {
        if ($periodDays <= 0 || $days >= $periodDays) {
            return $monthlyPrice;
        }

        return intdiv($monthlyPrice * $days * 2 + $periodDays, $periodDays * 2);
    }

    /**
     * Monthly paid packages carry Smart Scan as a line on their own invoice. With Hub sign-in PMS does not issue
     * package invoices, so Smart Scan then gets its own monthly invoice (Smart Scan is always bought in PMS).
     */
    public function billsWithPackage(UserManagement $management): bool
    {
        $package = $management->package;

        return !HubMode::enabled() && $package !== null && (int) $package->price > 0 && (int) ($package->commission_rate ?? 0) === 0
            && strtolower((string) $package->price_mode) === 'monthly' && $management->end_date !== null
            && $management->end_date->gt(today());
    }

    // ---------------------------------------------------------------- buying

    /**
     * The account admin confirms. Returns the invoice to pay: a new one, the one already open for Smart Scan,
     * or the open package renewal invoice with Smart Scan added to it, so the customer pays once.
     */
    public function purchase(User $actor, User $account): Invoice
    {
        return DB::transaction(function () use ($actor, $account) {
            $management = UserManagement::where('user_id', $account->id)->lockForUpdate()->first();
            if ($reason = $this->blocker($actor, $account, $management)) {
                throw ValidationException::withMessages(['smart_scan' => $reason]);
            }
            $addon = SubscriptionAddon::where('user_management_id', $management->id)
                ->where('addon', SubscriptionAddon::SMART_SCAN)->lockForUpdate()->first();
            if ($addon?->isOn()) {
                throw ValidationException::withMessages(['smart_scan' => __('Smart Scan is already on for your account.')]);
            }
            if ($addon && ($open = $this->openInvoice($addon))) {
                return $open;
            }

            $quote = $this->quote($management);
            $addon ??= new SubscriptionAddon(['user_management_id' => $management->id, 'addon' => SubscriptionAddon::SMART_SCAN]);
            $addon->fill([
                'status' => SubscriptionAddon::STATUS_PENDING, 'monthly_price' => $quote['monthly_price'],
                'with_package' => $quote['with_package'], 'started_on' => null, 'ends_on' => null,
                'cancelled_at' => null, 'bought_by' => $actor->id,
            ])->save();

            $first = [
                'subscription_addon_id' => $addon->id, 'paid_until' => $quote['until']->toDateString(),
                'amount' => $quote['today'],
                'description' => $this->lineText($quote['from'], $quote['until'], $quote['days'] < $quote['period_days']),
            ];

            if ($quote['with_package'] && ($renewal = $this->openRenewalWithoutPayments($account))) {
                // The renewal is already issued: add this month's part and next month to it.
                $renewal->items()->create($first);
                $renewal->items()->create($this->packageLine($addon));
                $added = $quote['today'] + $addon->monthly_price;
                $renewal->update([
                    'total_amount' => $renewal->total_amount + $added,
                    'amount_balance' => $renewal->amount_balance + $added,
                ]);

                return $renewal->fresh();
            }

            $invoice = $this->newInvoice($account, $management, today()->addDays(self::DUE_DAYS));
            $invoice->items()->create($first);
            $invoice->update(['total_amount' => $first['amount'], 'amount_balance' => $first['amount']]);

            return $invoice->fresh();
        });
    }

    /** Turn off: stays on until the paid period ends and is left off the next invoice. */
    public function cancel(User $account): SubscriptionAddon
    {
        return DB::transaction(function () use ($account) {
            $addon = $this->lockedAddon($account);
            if (!$addon || !$addon->isOn() || $addon->status !== SubscriptionAddon::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['smart_scan' => __('Smart Scan is not on.')]);
            }
            $addon->update(['status' => SubscriptionAddon::STATUS_CANCELLING, 'cancelled_at' => now()]);

            return $addon;
        });
    }

    /** Undo turning off, before the paid period ends. */
    public function resume(User $account): SubscriptionAddon
    {
        return DB::transaction(function () use ($account) {
            $addon = $this->lockedAddon($account);
            if (!$addon || !$addon->isOn() || $addon->status !== SubscriptionAddon::STATUS_CANCELLING) {
                throw ValidationException::withMessages(['smart_scan' => __('Smart Scan is not being turned off.')]);
            }
            $addon->update(['status' => SubscriptionAddon::STATUS_ACTIVE, 'cancelled_at' => null]);

            return $addon;
        });
    }

    // ---------------------------------------------------------------- billing hooks

    /** Smart Scan lines for a new package renewal invoice. Turned-off and unpaid add-ons are left out. */
    public function packageLines(UserManagement $management): array
    {
        $addon = self::installed() ? $this->addonFor($management) : null;
        if (!$addon || !$addon->with_package || $addon->status !== SubscriptionAddon::STATUS_ACTIVE) {
            return [];
        }

        return [$this->packageLine($addon)];
    }

    /**
     * A subscription invoice was paid in full: switch on the add-ons it pays for. A line with paid_until pays up
     * to that date; a line without it follows the package, so it pays up to the package's new end date.
     */
    public function invoicePaid(Invoice $invoice): void
    {
        if ($invoice->context !== Invoice::CONTEXT_SUBSCRIPTION || $invoice->amount_balance > 0 || !self::installed()) {
            return;
        }
        $items = $invoice->items()->whereNotNull('subscription_addon_id')->get();
        foreach ($items->groupBy('subscription_addon_id') as $addonId => $lines) {
            $addon = SubscriptionAddon::whereKey($addonId)->lockForUpdate()->first();
            if (!$addon) {
                continue;
            }
            $packageEnd = $addon->management()->value('end_date');
            $until = $lines->map(fn (InvoiceItem $line) => $line->paid_until ?? ($packageEnd ? Carbon::parse($packageEnd) : null))
                ->filter()->max();
            if (!$until) {
                continue;
            }
            $endsOn = $addon->ends_on && $addon->ends_on->gt($until) ? $addon->ends_on : $until;
            $addon->update([
                'status' => $addon->status === SubscriptionAddon::STATUS_CANCELLING ? $addon->status : SubscriptionAddon::STATUS_ACTIVE,
                'started_on' => $addon->started_on ?? today(),
                'ends_on' => $endsOn,
            ]);
        }
    }

    /**
     * Add-ons with their own monthly invoice (not billed with the package): issue the next month's invoice
     * $noticeDays before the paid period ends. One open invoice at a time.
     */
    public function ensureOwnRenewal(User $account, int $noticeDays): ?Invoice
    {
        if (!self::installed()) {
            return null;
        }

        return DB::transaction(function () use ($account, $noticeDays) {
            $management = UserManagement::where('user_id', $account->id)->first();
            $addon = $management ? SubscriptionAddon::where('user_management_id', $management->id)
                ->where('addon', SubscriptionAddon::SMART_SCAN)->lockForUpdate()->first() : null;
            if (!$addon || $addon->with_package || $addon->status !== SubscriptionAddon::STATUS_ACTIVE || !$addon->ends_on
                || today()->lt($addon->ends_on->copy()->subDays($noticeDays))) {
                return null;
            }
            if ($open = $this->openInvoice($addon)) {
                return $open;
            }
            $from = $addon->ends_on->gt(today()) ? $addon->ends_on->copy() : today();
            $until = $from->copy()->addMonthNoOverflow();
            $invoice = $this->newInvoice($account, $management, $addon->ends_on->gt(today()) ? $addon->ends_on : today()->addDays(self::DUE_DAYS));
            $invoice->items()->create([
                'subscription_addon_id' => $addon->id, 'paid_until' => $until->toDateString(),
                'amount' => $addon->monthly_price, 'description' => $this->lineText($from, $until, false),
            ]);
            $invoice->update(['total_amount' => $addon->monthly_price, 'amount_balance' => $addon->monthly_price]);

            return $invoice->fresh();
        });
    }

    // ---------------------------------------------------------------- helpers

    /** False until the add-on migration has run, so billing and pages keep working before it. */
    public static function installed(): bool
    {
        return Schema::hasTable('subscription_addons') && Schema::hasColumn('invoice_items', 'subscription_addon_id');
    }

    private function packageLine(SubscriptionAddon $addon): array
    {
        return [
            'subscription_addon_id' => $addon->id, 'paid_until' => null, 'amount' => $addon->monthly_price,
            'description' => __('Smart Scan add-on (monthly, with your package)'),
        ];
    }

    private function lineText(CarbonInterface $from, CarbonInterface $until, bool $part): string
    {
        return sprintf('%s (%s to %s%s)', __('Smart Scan add-on'), $from->format('d/m/Y'),
            $until->copy()->subDay()->format('d/m/Y'), $part ? ', '.__('part month') : '');
    }

    private function openRenewalWithoutPayments(User $account): ?Invoice
    {
        return Invoice::where('user_id', $account->id)->where('context', Invoice::CONTEXT_SUBSCRIPTION)
            ->where('type', Invoice::TYPE_SUBSCRIPTION)->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_OVERDUE])
            ->where('amount_paid', 0)->whereDoesntHave('payments', fn ($q) => $q->where('status', 'pending'))
            ->lockForUpdate()->latest()->first();
    }

    private function newInvoice(User $account, UserManagement $management, CarbonInterface $due): Invoice
    {
        return Invoice::create([
            'context' => Invoice::CONTEXT_SUBSCRIPTION,
            'billable_type' => UserManagement::class,
            'billable_id' => $management->id,
            'user_id' => $account->id,
            'invoice_no' => app(DocumentSequenceService::class)->generateInvoiceNumber($this->systemAdminOrFail()),
            'document_template_id' => DocumentTemplate::where('category', 'invoice')->where('status', 'active')
                ->whereHas('user', fn ($q) => $q->where('email', 'admin@anysio.com'))->value('id'),
            'type' => Invoice::TYPE_SMART_SCAN,
            'period' => today()->startOfMonth()->toDateString(),
            'due_date' => $due->toDateString(),
            'total_amount' => 0,
            'amount_paid' => 0,
            'amount_balance' => 0,
            'status' => Invoice::STATUS_UNPAID,
        ]);
    }

    private function lockedAddon(User $account): ?SubscriptionAddon
    {
        $managementId = UserManagement::where('user_id', $account->id)->value('id');

        return $managementId ? SubscriptionAddon::where('user_management_id', $managementId)
            ->where('addon', SubscriptionAddon::SMART_SCAN)->lockForUpdate()->first() : null;
    }

    private function systemAdmin(): ?User
    {
        return User::where('role', User::ROLE_ADMIN)->oldest()->orderBy('id')->first();
    }

    private function systemAdminOrFail(): User
    {
        return $this->systemAdmin() ?? throw new \RuntimeException('No system admin account.');
    }
}
