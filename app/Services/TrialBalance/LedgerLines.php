<?php

namespace App\Services\TrialBalance;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The debit and credit rules. Turns invoices, receipts, wallet movements and check-out refunds into
 * ledger lines, without storing anything: day, account, fee_type_id, amount, side, kind, ref_id, invoice_id, refund_id.
 *
 * amount is in cents, debit positive and credit negative, and the lines of one record always add up to zero.
 * side says which column the line belongs to: 1 debit, -1 credit.
 * A part that cannot be matched goes to the DIFFERENCE account, so it is seen and never hidden.
 */
final class LedgerLines
{
    public const CASH = 'cash';
    public const BANK = 'bank';
    public const RECEIVABLE_OWNERS = 'receivable_owners';
    public const RECEIVABLE_TENANTS = 'receivable_tenants';
    public const DEPOSITS = 'deposits';
    public const WALLET = 'wallet';
    public const DEDUCTIONS = 'deductions';
    public const DIFFERENCE = 'difference';
    /** Invoice items: the fee type decides the real account (see ChartOfAccounts). */
    public const FEE = 'fee';

    public const INVOICE = 'invoice';
    public const VOID = 'void';
    public const PAYMENT = 'payment';
    public const EXTRA = 'overpayment_credit';
    public const WALLET_PART = 'invoice_payment';
    public const REFUND = 'refund_payout';

    /** Kinds that bring real money in on the day. */
    public const MONEY_IN = [self::PAYMENT, self::EXTRA, self::WALLET_PART];

    /** @param Builder $invoices Invoices of the account @param Builder $leases Leases of the account */
    public function query(Builder $invoices, Builder $leases): QueryBuilder
    {
        return DB::query()->fromSub($this->unionAll($this->sources($invoices, $leases)), 'ledger_lines');
    }

    /**
     * What stood in each account before the day, and the debit and credit of the day itself.
     * Every source is added up on its own first, which is much faster than adding up all lines together,
     * so the same account can come back more than once.
     */
    public function totals(Builder $invoices, Builder $leases, string $date): Collection
    {
        return $this->unionAll(array_map(fn (QueryBuilder $source) => DB::query()->fromSub($source, 'ledger_lines')
            ->where('day', '<=', $date)->groupBy('account', 'fee_type_id', 'kind')
            ->selectRaw('account, fee_type_id, kind,
                SUM(CASE WHEN day < ? THEN amount ELSE 0 END) as opening,
                SUM(CASE WHEN day = ? AND side = 1 THEN amount ELSE 0 END) as debit,
                SUM(CASE WHEN day = ? AND side = -1 THEN -amount ELSE 0 END) as credit', [$date, $date, $date]),
            $this->sources($invoices, $leases)))->get();
    }

    /** @return QueryBuilder[] */
    private function sources(Builder $invoices, Builder $leases): array
    {
        return [...$this->invoiceLines($invoices), ...$this->paymentLines($invoices), ...$this->walletLines($invoices), ...$this->refundLines($leases)];
    }

    private function unionAll(array $queries): QueryBuilder
    {
        $first = array_shift($queries);
        foreach ($queries as $query) $first->unionAll($query);

        return $first;
    }

    /** Raised: Dr receivable, Cr each fee. Voided: the same lines the other way round, on the day it was voided. */
    private function invoiceLines(Builder $invoices): array
    {
        $receivable = $this->receivable();
        $raised = 'DATE(i.created_at)';
        $voided = 'DATE(COALESCE(i.voided_at, i.updated_at))';
        $sums = fn () => DB::table('invoice_items')->groupBy('invoice_id')->selectRaw('invoice_id, SUM(amount) as total');
        $lines = [];
        foreach ([[self::INVOICE, $raised, ''], [self::VOID, $voided, '-']] as [$kind, $day, $sign]) {
            $opposite = $sign === '' ? '-' : '';
            $base = fn () => $this->invoices($invoices)->when($kind === self::VOID, fn ($q) => $q->where('i.status', Invoice::STATUS_VOID));
            $lines[] = $base()->selectRaw($this->columns($day, $receivable, "{$sign}i.total_amount", $kind, 'i.id', 'i.id'));
            $lines[] = $base()->join('invoice_items as ii', 'ii.invoice_id', '=', 'i.id')
                ->selectRaw($this->columns($day, "'".self::FEE."'", "{$opposite}ii.amount", $kind, 'i.id', 'i.id', feeType: 'ii.fee_type_id'));
            // Old invoices may have no items, or items that do not add up to the total.
            $lines[] = $base()->leftJoinSub($sums(), 'item_sums', 'item_sums.invoice_id', '=', 'i.id')
                ->whereRaw('i.total_amount <> COALESCE(item_sums.total, 0)')
                ->selectRaw($this->columns($day, "'".self::DIFFERENCE."'", "{$opposite}(i.total_amount - COALESCE(item_sums.total, 0))", $kind, 'i.id', 'i.id'));
        }

        return $lines;
    }

    /** Dr cash, bank or wallet, Cr receivable. Check-out settlements are matched by refundLines(). */
    private function paymentLines(Builder $invoices): array
    {
        $amount = 'CAST(t.amount_applied AS SIGNED)'; // unsigned in MySQL, so it cannot be negated directly
        $day = 'DATE(COALESCE(t.payment_date, t.created_at))';
        $base = fn () => $this->invoices($invoices)->join('transactions as t', 't.invoice_id', '=', 'i.id')->whereNull('t.deleted_at');

        return [
            $base()->selectRaw($this->columns($day, $this->money('t.payment_method'), $amount, self::PAYMENT, 't.id', 'i.id')),
            $base()->selectRaw($this->columns($day, $this->receivable(), "-{$amount}", self::PAYMENT, 't.id', 'i.id')),
        ];
    }

    /**
     * Wallet movements of an invoice. A receipt paid fully from the wallet is already complete in paymentLines().
     * A receipt paid partly from the wallet carries only the cash or bank method, so its wallet part is moved here.
     */
    private function walletLines(Builder $invoices): array
    {
        $day = 'DATE(COALESCE(wt.payment_date, wt.created_at))';
        $moneyTypes = "('".self::EXTRA."', '".self::WALLET_PART."', 'wallet_correction')";
        $other = "CASE WHEN wt.type IN {$moneyTypes} THEN {$this->money('wt.payment_method')}
            WHEN wt.type IN ('refund', 'invoice_credit', 'invoice_credit_reversal') THEN {$this->receivable()}
            ELSE '".self::DIFFERENCE."' END";
        // The wallet part lowers the money debit of its own receipt instead of showing as money going out.
        $side = "CASE WHEN wt.type = '".self::WALLET_PART."' THEN 1 WHEN wt.amount < 0 THEN -1 ELSE 1 END";
        $base = fn () => $this->walletMovements($invoices)
            ->whereRaw("NOT (wt.type = '".self::WALLET_PART."' AND LOWER(TRIM(COALESCE(wt.payment_method, ''))) = 'wallet')");

        return [
            $base()->selectRaw($this->columns($day, "'".self::WALLET."'", '-wt.amount', null, 'wt.id', 'i.id', kindSql: 'wt.type')),
            $base()->selectRaw($this->columns($day, $other, 'wt.amount', null, 'wt.id', 'i.id', side: $side, kindSql: 'wt.type')),
        ];
    }

    /**
     * Paid check-out refund: Dr deposits and wallet given up, Cr what was paid out and what was kept.
     * The part used on unpaid invoices goes through DIFFERENCE, where the settlement receipts take it out again.
     */
    private function refundLines(Builder $leases): array
    {
        $gross = '(r.deposit_collected_cents + r.wallet_refund_cents)';
        $settled = "(CASE WHEN r.auto_deduction_cents < {$gross} THEN r.auto_deduction_cents ELSE {$gross} END)";
        $day = 'DATE(COALESCE(d.processed_at, d.created_at))';
        $line = fn (string $account, string $amount) => DB::table('refunds as r')->join('refund_disbursements as d', 'd.refund_id', '=', 'r.id')
            ->where('d.status', 'successful')->whereIn('r.lease_id', (clone $leases)->select('leases.id'))
            ->whereRaw("{$amount} <> 0")
            ->selectRaw($this->columns($day, $account, $amount, self::REFUND, 'r.id', 'NULL', refund: 'r.id'));

        return [
            $line("'".self::DEPOSITS."'", 'r.deposit_collected_cents'),
            $line("'".self::WALLET."'", 'r.wallet_refund_cents'),
            $line($this->money('d.method'), '-d.amount_cents'),
            $line("'".self::DIFFERENCE."'", "-{$settled}"),
            $line("'".self::DEDUCTIONS."'", "-({$gross} - {$settled} - d.amount_cents)"),
        ];
    }

    public function walletMovements(Builder $invoices): QueryBuilder
    {
        // reference_id is the invoice, or on some old rows its receipt.
        return DB::table('wallet_transactions as wt')->leftJoin('transactions as receipt', 'receipt.id', '=', 'wt.reference_id')
            ->join('invoices as i', fn ($join) => $join->on('i.id', '=', DB::raw('COALESCE(receipt.invoice_id, wt.reference_id)')))
            ->whereIn('i.id', (clone $invoices)->select('invoices.id'));
    }

    private function invoices(Builder $invoices): QueryBuilder
    {
        return DB::table('invoices as i')->whereIn('i.id', (clone $invoices)->select('invoices.id'));
    }

    private function receivable(): string
    {
        return "CASE WHEN i.lease_id IS NULL AND i.context = '".Invoice::CONTEXT_OWNER."' THEN '".self::RECEIVABLE_OWNERS."' ELSE '".self::RECEIVABLE_TENANTS."' END";
    }

    /** Where a payment method puts the money. Everything that is not cash reaches the bank. */
    private function money(string $column): string
    {
        $method = "LOWER(TRIM(COALESCE({$column}, '')))";

        return "CASE {$method} WHEN 'cash' THEN '".self::CASH."' WHEN 'wallet' THEN '".self::WALLET."'
            WHEN 'deposit' THEN '".self::DIFFERENCE."' WHEN 'checkout_settlement' THEN '".self::DIFFERENCE."'
            WHEN '' THEN '".self::DIFFERENCE."' ELSE '".self::BANK."' END";
    }

    private function columns(string $day, string $account, string $amount, ?string $kind, string $ref, string $invoice,
        string $feeType = 'NULL', ?string $side = null, ?string $kindSql = null, string $refund = 'NULL'): string
    {
        $side ??= "CASE WHEN {$amount} < 0 THEN -1 ELSE 1 END";
        $kindSql ??= "'{$kind}'";

        return "{$day} as day, {$account} as account, {$feeType} as fee_type_id, {$amount} as amount, {$side} as side,
            {$kindSql} as kind, {$ref} as ref_id, {$invoice} as invoice_id, {$refund} as refund_id";
    }
}
