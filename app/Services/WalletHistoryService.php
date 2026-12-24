<?php

namespace App\Services;

use App\Models\{Invoice, Transaction, Wallet, WalletTransaction};
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Read-only wallet ledger for one user (tenant or owner), newest first. */
class WalletHistoryService
{
    public const PER_PAGE = 20;

    /** Wallet types whose reference_id points to an invoice (or, historically, a receipt). */
    private const INVOICE_TYPES = ['invoice_payment', 'overpayment_credit', 'refund', 'invoice_credit', 'invoice_credit_reversal'];

    public function forUser(string $userId, int $perPage = self::PER_PAGE): array
    {
        $wallet = Wallet::where('user_id', $userId)->first();
        if (!$wallet) {
            return [
                'walletCents' => 0,
                'transactions' => new LengthAwarePaginator([], 0, $perPage, LengthAwarePaginator::resolveCurrentPage('wallet_page'), [
                    'path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'wallet_page',
                ]),
            ];
        }

        $transactions = $wallet->transactions()
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage, ['*'], 'wallet_page')
            ->withQueryString();

        $this->describe($transactions->getCollection(), $wallet);

        return ['walletCents' => (int) $wallet->balance, 'transactions' => $transactions];
    }

    /** Adds label, details and balance_after_cents to each row without N+1 queries. */
    private function describe(Collection $rows, Wallet $wallet): void
    {
        if ($rows->isEmpty()) return;

        $references = $rows->whereIn('type', self::INVOICE_TYPES)->pluck('reference_id')->filter()->unique()->values();
        // Voided invoices stay readable for the history; a reference may also be a receipt id.
        $invoices = Invoice::withTrashed()->whereIn('id', $references)->get(['id', 'invoice_no'])->keyBy('id');
        $receipts = Transaction::withTrashed()->with(['invoice' => fn ($query) => $query->withTrashed()->select(['id', 'invoice_no'])])
            ->whereIn('id', $references->diff($invoices->keys()))->get(['id', 'invoice_id'])->keyBy('id');

        // The balance after the newest row on this page = current balance minus all newer movements.
        $first = $rows->first();
        $newerCents = (int) WalletTransaction::where('wallet_id', $wallet->id)
            ->where(fn ($query) => $query->where('created_at', '>', $first->created_at)
                ->orWhere(fn ($tie) => $tie->where('created_at', $first->created_at)->where('id', '>', $first->id)))
            ->sum('amount');
        $balanceAfter = (int) $wallet->balance - $newerCents;

        foreach ($rows as $row) {
            $invoiceNo = $invoices->get($row->reference_id)?->invoice_no
                ?? $receipts->get($row->reference_id)?->invoice?->invoice_no;
            [$row->label, $row->details] = $this->text($row, $invoiceNo);
            $row->balance_after_cents = $balanceAfter;
            $balanceAfter -= (int) $row->amount;
        }
    }

    private function text(WalletTransaction $row, ?string $invoiceNo): array
    {
        $invoice = $invoiceNo ? 'invoice '.$invoiceNo : 'an invoice';

        return match ($row->type) {
            'invoice_payment' => ['Invoice payment', 'Paid '.$invoice.' from the wallet'],
            'overpayment_credit' => ['Overpayment', 'Excess payment on '.$invoice.' kept in the wallet'],
            'refund' => ['Voided invoice refund', 'Amount paid on voided '.$invoice.' returned to the wallet'],
            'invoice_credit' => ['Invoice credit', 'Credit from '.$invoice.' added to the wallet'],
            'invoice_credit_reversal' => ['Invoice credit reversed', 'Credit from voided '.$invoice.' taken back'],
            'checkout_refund' => ['Checkout refund', 'Wallet balance paid out in the checkout settlement'],
            default => [Str::headline((string) $row->type), $row->remarks ?: '—'],
        };
    }
}
