<?php

namespace App\Services\TrialBalance;

use App\Models\{Invoice, Payment, Property, Transaction, User, Wallet};
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Mistakes that a balanced Trial Balance does not show. Each check lists at most LIMIT records. */
class DailyChecks
{
    public const LIMIT = 30;

    /** Receipts written by a check-out settlement or the wallet carry no bank reference of their own. */
    private const NOT_MONEY = ['wallet', 'deposit', 'checkout_settlement'];

    public function __construct(private readonly TrialBalanceReport $report) {}

    /** @return array<int, array{level: string, title: string, count: int, rows: Collection}> */
    public function run(User $manager, Carbon $day, ?Property $property = null): array
    {
        $scope = fn () => $this->report->invoices($manager, $property);

        return [
            $this->waitingProofs($scope),
            $this->repeatedReferences($scope, $day),
            $this->lateEntries($scope, $day),
            $this->voided($scope, $day),
            $this->unmatchedInvoices($scope),
            $this->unmatchedWallets($scope),
        ];
    }

    private function result(string $level, string $title, int $count, Collection $rows): array
    {
        return ['level' => $count ? $level : 'ok', 'title' => $title, 'count' => $count, 'rows' => $rows];
    }

    private function row(?Invoice $invoice, string $detail, ?int $cents = null): array
    {
        return ['document' => $invoice?->invoice_no ?? '-', 'invoice_no' => $invoice?->invoice_no, 'detail' => $detail,
            'place' => $this->report->placeOf($invoice), 'party' => $this->report->payerOf($invoice),
            'amount' => $cents === null ? null : Money::rm($cents)];
    }

    /** @return Collection<string, Invoice> */
    private function invoices(Collection $ids): Collection
    {
        return $this->report->withPeople(Invoice::query()->whereKey($ids->unique()->values()))->get()->keyBy('id');
    }

    private function waitingProofs(\Closure $scope): array
    {
        $query = Payment::query()->where('status', 'pending')->whereIn('invoice_id', $scope()->select('invoices.id'));
        $payments = (clone $query)->oldest()->limit(self::LIMIT)->get();
        $invoices = $this->invoices($payments->pluck('invoice_id'));

        return $this->result('warn', 'Payment proofs waiting for approval', $query->count(),
            $payments->map(fn (Payment $p) => $this->row($invoices[$p->invoice_id] ?? null, 'Uploaded '.$p->created_at?->format('d/m/Y'))));
    }

    /**
     * The same reference on receipts of different payers, or on different payment dates.
     * One transfer that pays several invoices of one payer on one day is normal and not listed.
     */
    private function repeatedReferences(\Closure $scope, Carbon $day): array
    {
        $receipts = fn () => $this->moneyReceipts($scope)->whereNotNull('transaction_ref')->where('transaction_ref', '!=', '');
        $references = $receipts()->whereDate('payment_date', $day->toDateString())->distinct()->pluck('transaction_ref');
        $found = $references->isEmpty() ? collect() : $references->chunk(500)->flatMap(fn ($chunk) => $receipts()->whereIn('transaction_ref', $chunk)
            ->get(['id', 'invoice_id', 'transaction_ref', 'payment_date', 'receipt_no', 'amount_applied']));
        $payers = $found->isEmpty() ? collect() : DB::table('invoices as i')->leftJoin('leases as l', 'l.id', '=', 'i.lease_id')
            ->whereIn('i.id', $found->pluck('invoice_id')->unique())->selectRaw('i.id, COALESCE(l.tenant_id, i.user_id) as payer')->pluck('payer', 'id');
        $repeated = $found->groupBy(fn ($t) => mb_strtolower(trim($t->transaction_ref)))->filter(fn (Collection $same) => $same
            ->map(fn ($t) => $payers->get($t->invoice_id).'|'.substr((string) $t->payment_date, 0, 10))->unique()->count() > 1);
        $rows = $repeated->flatten(1)->take(self::LIMIT);
        $invoices = $this->invoices($rows->pluck('invoice_id'));

        return $this->result('bad', 'Same bank reference on different payments', $repeated->count(), $rows->map(fn ($t) => $this->row(
            $invoices[$t->invoice_id] ?? null, 'Reference '.$t->transaction_ref.', receipt '.$t->receipt_no.', paid '.self::date($t->payment_date), (int) $t->amount_applied)));
    }

    /** Payments of another day entered on this day, and payments of this day entered later. */
    private function lateEntries(\Closure $scope, Carbon $day): array
    {
        $date = $day->toDateString();
        $query = $this->moneyReceipts($scope)->whereRaw('DATE(created_at) <> DATE(payment_date)')
            ->where(fn ($q) => $q->whereDate('payment_date', $date)->orWhereDate('created_at', $date));
        $receipts = (clone $query)->oldest()->limit(self::LIMIT)->get();
        $invoices = $this->invoices($receipts->pluck('invoice_id'));

        return $this->result('warn', 'Payments entered on a different day', $query->count(), $receipts->map(fn ($t) => $this->row(
            $invoices[$t->invoice_id] ?? null, 'Paid '.self::date($t->payment_date).', entered '.$t->created_at->format('d/m/Y'), (int) $t->amount_applied)));
    }

    private function voided(\Closure $scope, Carbon $day): array
    {
        $query = $scope()->where('invoices.status', Invoice::STATUS_VOID)->whereDate('invoices.voided_at', $day->toDateString());
        $invoices = $this->report->withPeople((clone $query)->limit(self::LIMIT))->get();

        return $this->result('info', 'Invoices voided on this day', $query->count(), $invoices->map(function (Invoice $invoice) {
            $reason = preg_match('/.*\[VOIDED [^\]]*\]\s*(.+)/s', (string) $invoice->remarks, $found) ? trim($found[1]) : 'No reason recorded';

            return $this->row($invoice, $reason, (int) $invoice->total_amount);
        }));
    }

    /** The paid amount on the invoice must equal its receipts. A credit invoice is settled into the wallet, without a receipt. */
    private function unmatchedInvoices(\Closure $scope): array
    {
        $receipts = DB::table('transactions')->whereNull('deleted_at')->groupBy('invoice_id')
            ->selectRaw('invoice_id, CAST(SUM(amount_applied) AS SIGNED) as received');
        $query = $scope()->leftJoinSub($receipts, 'receipts', 'receipts.invoice_id', '=', 'invoices.id')
            ->where('invoices.total_amount', '>', 0)->where('invoices.status', '!=', Invoice::STATUS_VOID)
            ->whereRaw('invoices.amount_paid <> COALESCE(receipts.received, 0)');
        $count = (clone $query)->count();
        $invoices = $count ? $this->report->withPeople($query->select('invoices.*')->selectRaw('COALESCE(receipts.received, 0) as received')->latest('invoices.created_at')->limit(self::LIMIT))->get() : collect();

        return $this->result('bad', 'Invoices that do not match their receipts', $count, $invoices->map(fn (Invoice $i) => $this->row(
            $i, 'Invoice shows '.Money::rm($i->amount_paid).' paid, receipts add up to '.Money::rm((int) $i->received))));
    }

    /** Wallets of this company's payers. The balance must equal the wallet's own history. */
    private function unmatchedWallets(\Closure $scope): array
    {
        $history = DB::table('wallet_transactions')->groupBy('wallet_id')->selectRaw('wallet_id, SUM(amount) as total');
        $tenants = DB::table('leases')->join('tenants', 'tenants.id', '=', 'leases.tenant_id')
            ->whereIn('leases.id', $scope()->whereNotNull('invoices.lease_id')->select('invoices.lease_id'))->select('tenants.user_id');
        $owners = $scope()->whereNull('invoices.lease_id')->where('invoices.context', Invoice::CONTEXT_OWNER)->whereNotNull('invoices.user_id')->select('invoices.user_id');
        $query = Wallet::query()->leftJoinSub($history, 'history', 'history.wallet_id', '=', 'wallets.id')
            ->where(fn (Builder $q) => $q->whereIn('wallets.user_id', $tenants)->orWhereIn('wallets.user_id', $owners))
            ->whereRaw('CAST(wallets.balance AS SIGNED) <> COALESCE(history.total, 0)');
        $count = (clone $query)->count();
        $wallets = $count ? $query->with('user:id,name')->select('wallets.*')->selectRaw('COALESCE(history.total, 0) as history_total')->limit(self::LIMIT)->get() : collect();

        return $this->result('bad', 'Wallets that do not match their history', $count, $wallets->map(fn (Wallet $w) => [
            'document' => 'Wallet', 'invoice_no' => null, 'place' => null, 'party' => $w->user?->name, 'amount' => null,
            'detail' => 'Balance '.Money::rm((int) $w->balance).', history adds up to '.Money::rm((int) $w->history_total)]));
    }

    private function moneyReceipts(\Closure $scope): Builder
    {
        return Transaction::query()->whereIn('invoice_id', $scope()->select('invoices.id'))
            ->whereRaw('LOWER(COALESCE(payment_method, \'\')) NOT IN (?, ?, ?)', self::NOT_MONEY);
    }

    private static function date(?string $date): string
    {
        return $date ? Carbon::parse($date)->format('d/m/Y') : '-';
    }
}
