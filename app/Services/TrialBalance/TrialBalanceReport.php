<?php

namespace App\Services\TrialBalance;

use App\Models\{Invoice, Lease, Property, Refund, Room, Transaction, TrialBalanceCheck, Unit, User};
use App\Services\OwnerBillingService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The Trial Balance of one management company for one day. Read only, except for the daily sign-off. */
class TrialBalanceReport
{
    public const PER_PAGE = 50;

    public function __construct(private readonly LedgerLines $ledger, private readonly OwnerBillingService $places) {}

    /** Billing between Anysio and the company (subscriptions) is not part of the company's books. */
    public function invoices(User $manager, ?Property $property = null): Builder
    {
        return Invoice::query()->visibleTo($manager->id, $manager->id)
            ->where(fn ($q) => $q->whereNull('invoices.context')->orWhere('invoices.context', '!=', Invoice::CONTEXT_SUBSCRIPTION))
            ->when($property, fn ($q) => $q->where(fn ($in) => $in
                ->where(fn ($billed) => $this->inProperty($billed, 'billable', $property))
                ->orWhereHas('lease', fn ($lease) => $this->inProperty($lease, 'leasable', $property))));
    }

    private function leases(User $manager, ?Property $property): Builder
    {
        return Invoice::statementLeases($manager->id, $manager->id)
            ->when($property, fn ($q) => $q->where(fn ($in) => $this->inProperty($in, 'leasable', $property)));
    }

    /** The property itself, its units and their rooms. */
    private function inProperty(Builder $query, string $morph, Property $property): void
    {
        $units = Unit::query()->where('property_id', $property->id)->select('id');
        $query->where(fn ($q) => $q
            ->where(fn ($p) => $p->where("{$morph}_type", (new Property)->getMorphClass())->where("{$morph}_id", $property->id))
            ->orWhere(fn ($u) => $u->where("{$morph}_type", (new Unit)->getMorphClass())->whereIn("{$morph}_id", $units))
            ->orWhere(fn ($r) => $r->where("{$morph}_type", (new Room)->getMorphClass())
                ->whereIn("{$morph}_id", Room::query()->whereIn('unit_id', clone $units)->select('id'))));
    }

    private function lines(User $manager, ?Property $property): QueryBuilder
    {
        return $this->ledger->query($this->invoices($manager, $property), $this->leases($manager, $property));
    }

    /**
     * @return array{chart: ChartOfAccounts, accounts: Collection, groups: Collection, totals: array, balanced: bool, difference: int, day_figures: array, summary: array}
     */
    public function build(User $manager, Carbon $day, ?Property $property = null): array
    {
        $date = $day->toDateString();
        $rows = $this->ledger->totals($this->invoices($manager, $property), $this->leases($manager, $property), $date);
        $chart = ChartOfAccounts::for($manager->id, $rows->pluck('fee_type_id')->filter()->unique()->values()->all());

        $figures = [];
        foreach ($rows as $row) {
            $key = $chart->keyFor($row->account, $row->fee_type_id);
            foreach (['opening', 'debit', 'credit'] as $column) $figures[$key][$column] = ($figures[$key][$column] ?? 0) + (int) $row->$column;
        }
        $accounts = $chart->accounts()->map(function (array $account) use ($figures) {
            $figure = ($figures[$account['key']] ?? []) + ['opening' => 0, 'debit' => 0, 'credit' => 0];
            if ($account['key'] === LedgerLines::DIFFERENCE) {
                // A check-out settlement passes through on both sides; only what stays behind matters.
                $net = $figure['debit'] - $figure['credit'];
                $figure = ['opening' => $figure['opening'], 'debit' => max(0, $net), 'credit' => max(0, -$net)];
            }

            return $account + $figure + ['closing' => $figure['opening'] + $figure['debit'] - $figure['credit']];
        })->filter(fn (array $a) => $a['opening'] || $a['debit'] || $a['credit']
            || ($a['group'] !== 'income' && !in_array($a['key'], [ChartOfAccounts::OWNERS_PAYABLE, LedgerLines::DIFFERENCE], true)));

        $totals = [
            'opening' => $accounts->sum('opening'), 'debit' => $accounts->sum('debit'), 'credit' => $accounts->sum('credit'),
            'closing_debit' => $accounts->sum(fn ($a) => max(0, $a['closing'])), 'closing_credit' => $accounts->sum(fn ($a) => max(0, -$a['closing'])),
        ];

        return [
            'chart' => $chart, 'accounts' => $accounts, 'groups' => $accounts->groupBy('group', true), 'totals' => $totals,
            'balanced' => $totals['opening'] === 0 && $totals['debit'] === $totals['credit'] && $totals['closing_debit'] === $totals['closing_credit'],
            'difference' => $accounts->get(LedgerLines::DIFFERENCE)['closing'] ?? 0,
            'day_figures' => $this->dayFigures($rows),
            'summary' => $this->summary($manager, $property, $date, $rows, $accounts),
        ];
    }

    private function summary(User $manager, ?Property $property, string $date, Collection $rows, Collection $accounts): array
    {
        $in = fn (string $account) => (int) $rows->where('account', $account)->whereIn('kind', LedgerLines::MONEY_IN)->sum(fn ($r) => $r->debit - $r->credit);
        $receivables = [LedgerLines::RECEIVABLE_OWNERS, LedgerLines::RECEIVABLE_TENANTS];
        $billed = fn (string $kind) => (int) $rows->whereIn('account', $receivables)->where('kind', $kind)->sum(fn ($r) => $r->debit - $r->credit);
        $counts = fn (string $column) => $this->invoices($manager, $property)
            ->where($column, '>=', $date)->where($column, '<', Carbon::parse($date)->addDay()->toDateString());

        return [
            'cash_in' => $in(LedgerLines::CASH), 'bank_in' => $in(LedgerLines::BANK),
            'raised' => $billed(LedgerLines::INVOICE), 'raised_count' => $counts('invoices.created_at')->count(),
            'voided' => -$billed(LedgerLines::VOID), 'voided_count' => $counts('invoices.voided_at')->where('invoices.status', Invoice::STATUS_VOID)->count(),
            'paid_out' => (int) $rows->whereIn('account', [LedgerLines::CASH, LedgerLines::BANK])->where('kind', LedgerLines::REFUND)->sum(fn ($r) => $r->credit - $r->debit),
            'to_collect' => (int) $accounts->only($receivables)->sum('closing'),
        ];
    }

    /** What happened in one account on the day, one row per record. */
    public function entries(User $manager, Carbon $day, string $accountKey, ?Property $property = null, int $page = 1): LengthAwarePaginator
    {
        $chart = ChartOfAccounts::for($manager->id, $this->invoices($manager, $property)->join('invoice_items as used', 'used.invoice_id', '=', 'invoices.id')
            ->whereNotNull('used.fee_type_id')->distinct()->pluck('used.fee_type_id')->all());
        abort_unless($chart->accounts()->has($accountKey), 404, 'This account was not found.');
        $isFee = fn ($q) => $q->where('account', LedgerLines::FEE);
        $query = $this->lines($manager, $property)->where('day', $day->toDateString())->where(fn ($q) => $q
            ->where(fn ($own) => $own->where('account', $accountKey)->where('account', '!=', LedgerLines::FEE))
            ->orWhere(fn ($fee) => $isFee($fee)->whereIn('fee_type_id', $chart->feeTypesOf($accountKey)))
            ->when($accountKey === ChartOfAccounts::OTHER_FEES, fn ($none) => $none->orWhere(fn ($fee) => $isFee($fee)->where(fn ($f) => $f
                ->whereNull('fee_type_id')->orWhereNotIn('fee_type_id', $chart->knownFeeTypes())))))
            ->groupBy('kind', 'ref_id', 'invoice_id', 'refund_id')
            ->selectRaw('kind, ref_id, invoice_id, refund_id, SUM(CASE WHEN side = 1 THEN amount ELSE 0 END) as debit, SUM(CASE WHEN side = -1 THEN -amount ELSE 0 END) as credit');
        $total = DB::query()->fromSub(clone $query, 'entries')->count();
        $rows = $query->orderBy('kind')->orderBy('ref_id')->forPage($page, self::PER_PAGE)->get();

        return new LengthAwarePaginator($this->describe($rows), $total, self::PER_PAGE, $page);
    }

    private function describe(Collection $rows): Collection
    {
        $receipts = Transaction::with('approver:id,name')->whereKey($rows->where('kind', LedgerLines::PAYMENT)->pluck('ref_id'))->get()->keyBy('id');
        $refunds = Refund::with(['payer:id,name', 'lease.tenant.user:id,name'])->whereKey($rows->pluck('refund_id')->filter())->get()->keyBy('id');
        $refunds->loadMissing(['lease.leasable' => fn (MorphTo $place) => $place->morphWith([Room::class => ['unit.property'], Unit::class => ['property']])]);
        $invoices = $this->withPeople(Invoice::query()->whereKey($rows->pluck('invoice_id')->filter()->unique()))->get()->keyBy('id');

        return $rows->map(function (object $row) use ($receipts, $refunds, $invoices) {
            $invoice = $invoices->get($row->invoice_id);
            $receipt = $receipts->get($row->ref_id);
            $refund = $refunds->get($row->refund_id);
            [$document, $detail] = match ($row->kind) {
                LedgerLines::INVOICE => [$invoice?->invoice_no, 'Invoice raised'],
                LedgerLines::VOID => [$invoice?->invoice_no, 'Invoice voided'],
                LedgerLines::PAYMENT => [$receipt?->receipt_no ?: 'Payment', 'Payment by '.self::method($receipt?->payment_method).' for '.$invoice?->invoice_no],
                LedgerLines::EXTRA => [$invoice?->invoice_no, 'Extra payment kept in the wallet'],
                LedgerLines::WALLET_PART => [$invoice?->invoice_no, 'Part paid from the wallet'],
                'refund' => [$invoice?->invoice_no, 'Payment of the voided invoice moved to the wallet'],
                'invoice_credit' => [$invoice?->invoice_no, 'Credit invoice moved to the wallet'],
                'invoice_credit_reversal' => [$invoice?->invoice_no, 'Credit taken back from the wallet'],
                'wallet_correction' => [$invoice?->invoice_no, 'Wrong payment taken out'],
                LedgerLines::REFUND => [$refund?->refund_number, 'Check-out refund'],
                default => [$invoice?->invoice_no, ucfirst(str_replace('_', ' ', $row->kind))],
            };

            return ['document' => $document ?: '-', 'detail' => $detail, 'invoice_no' => $invoice?->invoice_no,
                'place' => $refund ? $this->label($refund->lease?->leasable) : $this->placeOf($invoice),
                'party' => $refund ? $refund->lease?->tenant?->user?->name : $this->payerOf($invoice),
                'by' => $receipt?->approver?->name ?? $refund?->payer?->name,
                'debit' => (int) $row->debit, 'credit' => (int) $row->credit];
        });
    }

    public static function method(?string $method): string
    {
        return $method ? ucfirst(str_replace('_', ' ', $method)) : 'a method not recorded';
    }

    public function withPeople(Builder $invoices): Builder
    {
        $places = fn (MorphTo $place) => $place->morphWith([Room::class => ['unit.property'], Unit::class => ['property']]);

        return $invoices->with(['user:id,name', 'lease.tenant.user:id,name', 'lease.leasable' => $places, 'billable' => $places]);
    }

    public function placeOf(?Invoice $invoice): ?string
    {
        return $this->label($invoice?->lease?->leasable ?? $invoice?->billable);
    }

    public function payerOf(?Invoice $invoice): ?string
    {
        return $invoice?->lease ? $invoice->lease->tenant?->user?->name : $invoice?->user?->name;
    }

    private function label(mixed $place): ?string
    {
        return $place instanceof Property || $place instanceof Unit || $place instanceof Room ? $this->places->placeLabel($place) : null;
    }

    /**
     * Debit and credit of the day before they are put into the company's accounts, kept with the sign-off
     * to notice a later change. Changing the account list alone is not a change.
     */
    private function dayFigures(Collection $rows): array
    {
        return $rows->groupBy(fn ($row) => trim($row->account.' '.$row->fee_type_id))
            ->map(fn (Collection $same) => [(int) $same->sum('debit'), (int) $same->sum('credit')])
            ->filter(fn (array $figure) => $figure[0] || $figure[1])->sortKeys()->all();
    }

    /** Identifies the figures a person was looking at when they pressed the button. */
    public static function fingerprint(array $report): string
    {
        return hash('sha256', json_encode($report['day_figures']));
    }

    public function check(User $manager, Carbon $day): ?TrialBalanceCheck
    {
        return TrialBalanceCheck::with('checker:id,name')->where('user_id', $manager->id)->whereDate('day', $day->toDateString())->first();
    }

    /** Saves the sign-off, unless the figures changed after the page was opened. */
    public function markChecked(User $manager, Carbon $day, array $data, User $by): TrialBalanceCheck
    {
        return DB::transaction(function () use ($manager, $day, $data, $by) {
            User::whereKey($manager->id)->lockForUpdate()->first(); // two people pressing the button at once
            $report = $this->build($manager, $day);
            if (!hash_equals(self::fingerprint($report), $data['seen'])) {
                throw ValidationException::withMessages(['seen' => 'The figures of this day changed after you opened the page. Look at them again, then mark the day as checked.']);
            }
            $check = $this->check($manager, $day) ?? new TrialBalanceCheck(['user_id' => $manager->id, 'day' => $day->toDateString()]);
            $check->fill([
                'cash_counted' => $data['cash'], 'cash_recorded' => $report['summary']['cash_in'],
                'bank_counted' => $data['bank'], 'bank_recorded' => $report['summary']['bank_in'],
                'figures' => $report['day_figures'], 'remarks' => $data['remarks'], 'checked_by' => $by->id, 'checked_at' => now(),
            ])->save();

            return $check;
        });
    }
}
