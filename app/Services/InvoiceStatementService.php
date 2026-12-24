<?php

namespace App\Services;

use App\Models\{DocumentTemplate, Invoice, Lease, Property, Room, Unit, User, Wallet};
use App\Support\Money;
use App\Traits\RoleBasedDataTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;

/**
 * Statement of account: charges, payments and a running balance, oldest first. Read only.
 * Covers everything the viewer can see, one property, unit or room, or one lease.
 *
 * The balance always equals what is still unpaid on the listed invoices:
 * - Voided invoices are left out together with their payments, because voiding returns the money to the wallet.
 * - Payments count what was applied to the invoice. Any excess is in the payer's wallet, shown separately.
 * - A credit invoice (total below zero) is paid into the wallet, so a second line takes it out of this account.
 */
class InvoiceStatementService
{
    use RoleBasedDataTrait;

    public const PER_PAGE = 50;

    /** The layout that comes with Anysio, for an account that has not made its own. */
    public const STANDARD_TEMPLATE = 'standard';

    public function __construct(
        private readonly LeaseManagementResolver $managers,
        private readonly OwnerBillingService $ownerBilling,
        private readonly InvoiceService $invoices,
    ) {}

    public static function filterRules(): array
    {
        return [
            'statement_from' => ['nullable', 'date_format:Y-m-d'],
            'statement_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:statement_from'],
            'statement_place' => ['nullable', 'string', 'regex:/^('.implode('|', array_keys(OwnerBillingService::TARGETS)).'):\w+$/'],
            'statement_payer' => ['nullable', Rule::in([Invoice::CONTEXT_OWNER, Invoice::CONTEXT_TENANT])],
            'statement_page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public static function filterMessages(): array
    {
        return [
            'statement_to.after_or_equal' => 'The From date must be on or before the To date.',
            'statement_from.date_format' => 'Enter the From date as dd/mm/yyyy.',
            'statement_to.date_format' => 'Enter the To date as dd/mm/yyyy.',
        ];
    }

    /**
     * Invoices the statement is about. Subscriptions are between Anysio and the account, so they are left out.
     * A place counts what was billed to exactly that place, not to its units or rooms.
     */
    public function scope(?string $actualId, ?string $effectiveId, bool $superAdmin, ?Lease $lease = null, Property|Unit|Room|null $place = null): Builder
    {
        return Invoice::query()->visibleTo($actualId, $effectiveId, $superAdmin)
            ->where(fn ($q) => $q->whereNull('context')->orWhere('context', '!=', Invoice::CONTEXT_SUBSCRIPTION))
            ->when($lease, fn ($q) => $q->forLease($lease->id))
            ->when($place, fn ($q) => $q->forPlace($place));
    }

    /** The place of a "unit:ID" filter, or null when the viewer has no invoice to see on it. */
    public function findPlace(string $key, ?string $actualId, ?string $effectiveId, bool $superAdmin): Property|Unit|Room|null
    {
        [$type, $id] = explode(':', $key, 2);
        $place = (OwnerBillingService::TARGETS[$type])::query()->find($id);

        return $place && $this->scope($actualId, $effectiveId, $superAdmin, null, $place)->exists() ? $place : null;
    }

    /** Every place the viewer has invoices on, as choices for the filter. */
    public function placeOptions(?string $actualId, ?string $effectiveId, bool $superAdmin): array
    {
        $invoices = fn () => $this->scope($actualId, $effectiveId, $superAdmin);
        $billed = $invoices()->whereNotNull('billable_id')->toBase()->distinct()->get(['billable_type as type', 'billable_id as id']);
        $leased = DB::table('leases')->whereIn('id', $invoices()->whereNotNull('lease_id')->select('lease_id'))
            ->distinct()->get(['leasable_type as type', 'leasable_id as id']);
        $ids = $billed->concat($leased)->groupBy('type')->map(fn ($rows) => $rows->pluck('id')->unique());

        return collect(OwnerBillingService::TARGETS)->flatMap(function (string $class, string $type) use ($ids) {
            $placeIds = $ids->get((new $class)->getMorphClass());
            if (!$placeIds) return [];
            $places = $placeIds->chunk(500)->flatMap(fn ($chunk) => $class::query()->with(match ($class) {
                Room::class => ['unit.property'], Unit::class => ['property'], default => [],
            })->whereKey($chunk)->get());
            app(LeasableDisplayService::class)->prime($places);

            return $places->map(fn ($place) => ['value' => $type.':'.$place->getKey(), 'label' => $this->ownerBilling->placeLabel($place)])
                ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();
        })->values()->all();
    }

    /**
     * One page of the statement, or all of it when $page is null (for printing).
     *
     * @return array{rows: Collection, opening: int, closing: int, debits: int, credits: int, page: ?LengthAwarePaginator}
     */
    public function build(Builder $invoices, ?Carbon $from, Carbon $to, ?int $page = null): array
    {
        $until = fn () => DB::query()->fromSub($this->events($invoices), 'events')->where('day', '<=', $to->toDateString());
        $listed = fn () => $until()->when($from, fn ($q) => $q->where('day', '>=', $from->toDateString()));
        $net = fn (QueryBuilder $query) => (int) $query->selectRaw('COALESCE(SUM(debit - credit), 0) as net')->value('net');

        $opening = $from ? $net($until()->where('day', '<', $from->toDateString())) : 0;
        $totals = $listed()->selectRaw('COUNT(*) as events, COALESCE(SUM(debit), 0) as debits, COALESCE(SUM(credit), 0) as credits')->first();
        $ordered = fn () => $listed()->orderBy('day')->orderBy('step')->orderBy('recorded_at')->orderBy('doc_no')->orderBy('event_id');

        $balance = $opening;
        $paginator = null;
        if ($page !== null) {
            $before = ($page - 1) * self::PER_PAGE;
            if ($before > 0) $balance += $net(DB::query()->fromSub($ordered()->limit($before), 'earlier_pages'));
            $events = $ordered()->offset($before)->limit(self::PER_PAGE)->get();
            $paginator = new LengthAwarePaginator($events, (int) $totals->events, self::PER_PAGE, $page, ['pageName' => 'statement_page']);
        } else {
            $events = $ordered()->get();
        }
        $broughtForward = $balance;

        $rows = $this->rows($events)->map(function (array $row) use (&$balance) {
            $balance += $row['debit'] - $row['credit'];

            return $row + ['balance' => $balance];
        });

        return [
            'rows' => $rows, 'page' => $paginator, 'from' => $from, 'to' => $to,
            'opening' => $broughtForward,
            'closing' => $opening + (int) $totals->debits - (int) $totals->credits,
            'debits' => (int) $totals->debits, 'credits' => (int) $totals->credits,
        ];
    }

    /**
     * One row per invoice, payment and credit moved to the wallet, light enough to add up the whole account.
     * The amounts match the lines rows() shows: every item on its own when the items add up to the invoice.
     */
    private function events(Builder $invoices): QueryBuilder
    {
        $counted = (clone $invoices)->where(fn ($q) => $q->whereNull('invoices.status')->orWhere('invoices.status', '!=', Invoice::STATUS_VOID))->select('invoices.id');
        $items = DB::table('invoice_items')->whereIn('invoice_id', clone $counted)->groupBy('invoice_id')
            ->selectRaw('invoice_id, SUM(amount) as total, SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) as credits');

        $charges = DB::table('invoices as i')->leftJoinSub($items, 'item_sums', 'item_sums.invoice_id', '=', 'i.id')->whereIn('i.id', clone $counted)
            ->selectRaw("i.id as event_id, 'charge' as kind, i.id as invoice_id, 0 as step, DATE(i.created_at) as day, i.created_at as recorded_at,
                i.invoice_no as doc_no, NULL as payment_method,
                CASE WHEN item_sums.total = i.total_amount THEN i.total_amount + item_sums.credits WHEN i.total_amount > 0 THEN i.total_amount ELSE 0 END as debit,
                CASE WHEN item_sums.total = i.total_amount THEN item_sums.credits WHEN i.total_amount < 0 THEN -i.total_amount ELSE 0 END as credit");
        $moved = DB::table('invoices as i')->whereIn('i.id', clone $counted)->where('i.total_amount', '<', 0)
            ->selectRaw("i.id as event_id, 'moved' as kind, i.id as invoice_id, 1 as step, DATE(i.created_at) as day, i.created_at as recorded_at,
                i.invoice_no as doc_no, NULL as payment_method, -i.total_amount as debit, 0 as credit");
        $payments = DB::table('transactions as t')->join('invoices as i', 'i.id', '=', 't.invoice_id')->whereNull('t.deleted_at')->whereIn('i.id', clone $counted)
            ->selectRaw("t.id as event_id, 'payment' as kind, i.id as invoice_id, 1 as step, DATE(COALESCE(t.payment_date, t.created_at)) as day, t.created_at as recorded_at,
                t.receipt_no as doc_no, t.payment_method, 0 as debit, CAST(t.amount_applied AS SIGNED) as credit");

        return $charges->unionAll($moved)->unionAll($payments);
    }

    /** The printed lines of these events. */
    private function rows(Collection $events): Collection
    {
        $invoices = $events->pluck('invoice_id')->unique()->chunk(500)->flatMap(fn ($ids) => Invoice::query()->with([
            'items.feeType:id,name', 'user:id,name', 'lease.tenant.user:id,name',
            'billable' => fn (MorphTo $place) => $place->morphWith([Room::class => ['unit.property'], Unit::class => ['property']]),
            'lease.leasable' => fn (MorphTo $place) => $place->morphWith([Room::class => ['unit.property'], Unit::class => ['property']]),
        ])->whereKey($ids)->get())->keyBy('id');

        return $events->flatMap(function (object $event) use ($invoices) {
            $invoice = $invoices->get($event->invoice_id);
            $row = [
                'date' => Carbon::parse($event->day), 'doc_no' => (string) $event->doc_no, 'detail' => null,
                'debit' => (int) $event->debit, 'credit' => (int) $event->credit,
                'place' => $this->placeOf($invoice), 'party' => $this->payerOf($invoice)?->name,
            ];

            return match ($event->kind) {
                'payment' => [['doc_no' => $event->doc_no ?: 'Payment', 'detail' => 'For '.$invoice->invoice_no,
                    'description' => 'Payment - '.ucwords(str_replace('_', ' ', $event->payment_method ?: 'not recorded'))] + $row],
                'moved' => [['description' => 'Credit moved to the wallet'] + $row],
                default => $this->chargeLines($invoice)->map(fn (array $line) => $line + $row)->all(),
            };
        })->values();
    }

    /** One line per item. Old invoices may have no items, or items that do not add up: then the total is what is owed. */
    private function chargeLines(Invoice $invoice): Collection
    {
        $month = $invoice->period ? ' - '.$invoice->period->format('F Y') : '';
        $line = fn (string $name, ?string $detail, int $cents) => [
            'description' => $name.$month, 'detail' => $detail, 'debit' => max(0, $cents), 'credit' => max(0, -$cents),
        ];
        if ($invoice->items->isNotEmpty() && (int) $invoice->items->sum('amount') === (int) $invoice->total_amount) {
            return $invoice->items->map(fn ($item) => $line($item->feeType?->name ?? 'Charge', $this->detail($item->description, $item->feeType?->name), (int) $item->amount));
        }

        return collect([$line($invoice->items->map(fn ($item) => $item->feeType?->name)->filter()->unique()->implode(', ') ?: 'Invoice', null, (int) $invoice->total_amount)]);
    }

    /** Item text worth printing: the reading dates of a water charge, or a note that says more than the fee name. */
    private function detail(?string $text, ?string $feeName): ?string
    {
        $text = trim((string) $text);
        if (preg_match('/^Water charges; (\d{4}-\d{2}-\d{2}) to (\d{4}-\d{2}-\d{2})/', $text, $dates)) {
            return 'Reading '.Carbon::parse($dates[1])->format('d/m/Y').' to '.Carbon::parse($dates[2])->format('d/m/Y');
        }
        $repeatsTheFee = strcasecmp($text, (string) $feeName) === 0 || preg_match('~^For \d{2}/\d{4}$~', $text);

        return $text === '' || $repeatsTheFee ? null : $text;
    }

    private function placeOf(Invoice $invoice): ?string
    {
        $place = $invoice->lease?->leasable ?? $invoice->billable;

        return $place instanceof Property || $place instanceof Unit || $place instanceof Room ? $this->ownerBilling->placeLabel($place) : null;
    }

    private function payerOf(Invoice $invoice): ?User
    {
        return $invoice->lease?->tenant?->user ?? $invoice->user;
    }

    /**
     * Who the statement is for: the unit, its owner and its address. A lease, or a statement of only the tenant's
     * invoices, names the tenant. A place without an owner names the people billed on it.
     *
     * @return array{place: string, name: string, phone: ?string, email: ?string, address: ?string, wallet: ?int, issuer: ?User, parties: array<string, ?string>}
     */
    public function account(Builder $invoices, Property|Unit|Room|null $place, ?Lease $lease = null, ?string $payer = null): array
    {
        $place ??= $lease?->leasable;
        $billed = (clone $invoices)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', Invoice::STATUS_VOID));
        $tenants = \App\Models\Tenants::with('user')->whereIn('id', $lease
            ? [$lease->tenant_id]
            : DB::table('leases')->whereIn('id', (clone $billed)->whereNotNull('lease_id')->select('lease_id'))->select('tenant_id'))->get();
        $tenantUsers = $tenants->pluck('user')->filter()->unique('id')->values();

        $owner = $place ? $this->ownerBilling->payerFor($place) : null;
        $owners = $owner ? collect([$owner])
            : User::whereIn('id', (clone $billed)->where('context', Invoice::CONTEXT_OWNER)->select('user_id'))->orderBy('name')->get();
        $contact = $owner ? $this->ownerBilling->billedTo($place, $owner, '') : [];

        $people = match (true) {
            $lease !== null || $payer === Invoice::CONTEXT_TENANT => $tenantUsers,
            $owner !== null => $owners,
            default => $owners->concat($tenantUsers)->unique('id')->values(),
        };
        $person = $people->count() === 1 ? $people->first() : null;
        $isOwner = $owner !== null && $person?->id === $owner->id;

        return [
            'place' => $place ? LeasableDisplayService::unitNumber($place) : '',
            'name' => $people->pluck('name')->concat($isOwner ? $contact['co_owners'] : [])->implode(', '),
            'phone' => $isOwner ? $contact['phone'] : ($person ? $person->phone ?? $tenants->first()?->phone : null),
            'email' => $person?->email,
            'address' => $place ? LeaseService::premisesAddress($place) : null,
            'wallet' => $person ? max(0, (int) Wallet::where('user_id', $person->id)->value('balance')) : null,
            'issuer' => $place ? $this->managers->letterheadIssuer((new Lease)->setRelation('leasable', $place)) : null,
            'parties' => $this->partyVariables('owner', $owners, $contact['phone'] ?? null)
                + $this->partyVariables('tenant', $tenantUsers, $tenants->first()?->phone),
        ];
    }

    /** The owner or tenant details other documents print too. Contact details only when it is one person. */
    private function partyVariables(string $party, Collection $people, ?string $phone = null): array
    {
        $person = $people->count() === 1 ? $people->first() : null;

        return [
            "{$party}_name" => $people->pluck('name')->implode(', '),
            "{$party}_phone" => $person ? ($person->phone ?? $phone) : null,
            "{$party}_email" => $person?->email,
        ];
    }

    /**
     * Statement templates the viewer can print with, their own account's first.
     *
     * @return Collection<int, DocumentTemplate>
     */
    private function templates(?User $issuer): Collection
    {
        $viewer = get_effective_user();
        $query = DocumentTemplate::query()->where('category', DocumentTemplate::CATEGORY_STATEMENT)->where('status', 'active');
        Gate::allows('super-admin')
            ? $query->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $issuer?->id))
            : $this->applyOwnershipFilter($query, $viewer, 'user_id');

        return $query->orderBy('title')->get()->sortBy(fn ($template) => $template->user_id === $viewer?->id ? 0 : 1)->values();
    }

    /** Everything the browser needs to fill in and print one statement with the chosen template. */
    public function document(array $statement, array $account, ?string $templateId = null): array
    {
        $issuer = $account['issuer'] ?? get_effective_user();
        $templates = $this->templates($issuer);
        $chosen = $templateId === null ? $templates->first() : $templates->firstWhere('id', $templateId);
        // The built-in layout only steps in when the account has no active statement template.
        $isStandard = $templates->isEmpty() && in_array($templateId, [null, self::STANDARD_TEMPLATE], true);
        abort_unless($chosen || $isStandard, 404, 'This template is no longer active. Choose another one.');

        $date = fn (?Carbon $day) => $day?->format('d/m/Y');
        $first = $statement['from'] ?? $statement['rows']->first()['date'] ?? $statement['to'];

        return [
            'templates' => $isStandard ? [['value' => self::STANDARD_TEMPLATE, 'label' => 'Standard Statement']]
                : $templates->map(fn ($template) => ['value' => $template->id, 'label' => $template->title])->all(),
            'template' => $chosen?->id ?? self::STANDARD_TEMPLATE,
            'html' => $chosen?->html_template ?? file_get_contents(resource_path('document-templates/defaults/statement.html')),
            'variables' => [
                'statement_date' => $date(today()),
                'statement_from' => $date($first),
                'statement_to' => $date($statement['to']),
                'property_unit_details' => $account['place'],
                'account_name' => $account['name'],
                'account_phone' => $account['phone'],
                'account_email' => $account['email'],
                'account_address' => $account['address'],
                'balance_brought_forward' => Money::amount($statement['opening']),
                'total_debit' => Money::amount($statement['debits']),
                'total_credit' => Money::amount($statement['credits']),
                'balance_due' => Money::amount($statement['closing']),
                'wallet_balance' => Money::amount($account['wallet'] ?? 0),
            ] + $account['parties'] + $this->invoices->letterheadFor($issuer),
            'items' => [
                'opening' => ['date' => $date($first), 'balance' => Money::amount($statement['opening'])],
                'rows' => $statement['rows']->map(fn ($row) => [
                    'date' => $date($row['date']), 'doc_no' => $row['doc_no'], 'description' => $row['description'], 'detail' => $row['detail'],
                    'debit' => Money::amount($row['debit']), 'credit' => Money::amount($row['credit']), 'balance' => Money::amount($row['balance']),
                ])->all(),
                'total' => ['debit' => Money::amount($statement['debits']), 'credit' => Money::amount($statement['credits']), 'balance' => Money::amount($statement['closing'])],
            ],
        ];
    }
}
