<?php

namespace App\Services\SmartScan;

use App\Models\Payment;
use Illuminate\Support\Carbon;

/**
 * Compares what was read from a tenant's payment proof with its invoice, for the person who records the payment.
 * Each check is ['ok' => bool, 'text' => string]. Adapted from Anysio Hub's Smart Receipt.
 */
class ReceiptCheck
{
    /** @return list<array{ok: bool, text: string}> */
    public function for(Payment $payment): array
    {
        $reading = (array) $payment->receipt_reading;
        if (($reading['printed']['is_payment_receipt'] ?? true) === false) {
            return [['ok' => false, 'text' => 'This does not look like a payment receipt.']];
        }
        $invoice = $payment->invoice;
        $money = fn (int $sen) => 'RM'.number_format($sen / 100, 2);

        $checks = [];
        $amount = $reading['amount_sen'] ?? null;
        $balance = (int) $invoice->amount_balance;
        // kind 'amount': the window compares it again with what it collects (balance, late penalty, processing fee).
        $checks[] = ['kind' => 'amount'] + match (true) {
            $amount === null => ['ok' => false, 'text' => 'The amount could not be read.'],
            $amount === $balance => ['ok' => true, 'text' => 'Amount '.$money($amount).' matches the invoice balance.'],
            default => ['ok' => false, 'text' => 'The receipt shows '.$money($amount).', but the invoice balance is '.$money($balance).'.'],
        };
        $checks[] = match ($reading['successful'] ?? null) {
            true => ['ok' => true, 'text' => 'Transfer status: '.($reading['printed']['status'] ?? 'Successful').'.'],
            false => ['ok' => false, 'text' => 'The receipt says "'.($reading['printed']['status'] ?? '').'": the transfer is not complete.'],
            default => ['ok' => false, 'text' => 'The transfer status could not be read.'],
        };

        $date = isset($reading['date']) ? Carbon::parse($reading['date']) : null;
        $issued = $invoice->created_at?->copy()->subDays(31)->startOfDay();
        $uploaded = $payment->created_at?->copy()->endOfDay();
        $checks[] = match (true) {
            $date === null => ['ok' => false, 'text' => 'The payment date could not be read.'],
            $uploaded && $date->gt($uploaded) => ['ok' => false, 'text' => 'Paid on '.$date->format('d/m/Y').', after the receipt was uploaded.'],
            $issued && $date->lt($issued) => ['ok' => false, 'text' => 'Paid on '.$date->format('d/m/Y').', long before this invoice: an old receipt?'],
            default => ['ok' => true, 'text' => 'Paid on '.$date->format('d/m/Y').'.'],
        };

        $used = $this->usedBefore($payment);
        $checks[] = match (true) {
            $used !== null => ['ok' => false, 'text' => $used],
            ReceiptValues::receiptKey($reading) === null => ['ok' => false, 'text' => 'The reference number could not be read, so reuse could not be checked.'],
            default => ['ok' => true, 'text' => 'This receipt was not used for another payment.'],
        };

        if (($reading['printed']['confidence'] ?? 'high') === 'low') {
            $checks[] = ['ok' => false, 'text' => 'Some characters were hard to read: compare the values with the receipt.'];
        }

        return $checks;
    }

    /** The same receipt (same file, or same transaction reference) sent earlier for another payment. */
    private function usedBefore(Payment $payment): ?string
    {
        $same = Payment::where('id', '<', $payment->getKey())->where('status', '!=', 'rejected')
            ->where(function ($query) use ($payment) {
                if ($payment->receipt_sha256) $query->orWhere('receipt_sha256', $payment->receipt_sha256);
                if ($payment->receipt_reference) $query->orWhere('receipt_reference', $payment->receipt_reference);
            })
            ->when(!$payment->receipt_sha256 && !$payment->receipt_reference, fn ($query) => $query->whereRaw('1 = 0'))
            ->with('invoice:id,invoice_no,lease_id')->latest('id')->first();
        if (!$same) return null;
        // Another account's invoice is not named: only that the receipt was used.
        $sameAccount = $same->invoice && $payment->invoice && $same->invoice->lease_id && $payment->invoice->lease_id
            && app(\App\Services\LeaseManagementResolver::class)->resolve($same->invoice->lease)?->id
                === app(\App\Services\LeaseManagementResolver::class)->resolve($payment->invoice->lease)?->id;
        return 'This receipt was already sent for '.($sameAccount ? 'invoice '.$same->invoice->invoice_no : 'another payment')
            .', uploaded '.$same->created_at?->format('d/m/Y').'.';
    }

    /** Values to fill the Record Payment form with, from what was read. */
    public function fill(Payment $payment): array
    {
        $reading = (array) $payment->receipt_reading;
        $printed = (array) ($reading['printed'] ?? []);
        $source = strtolower(($printed['bank'] ?? '').' '.($printed['payee'] ?? ''));
        // An e-wallet's own reference means an e-wallet, also when the app's name is not printed.
        $wallet = preg_match("/touch ?'?n ?go|tng|grab ?pay|boost|shopee ?pay|bigpay|setel/", $source) === 1
            || ReceiptValues::plainReference($printed['wallet_reference'] ?? null) !== null;
        $digitalBank = preg_match('/gx ?bank|aeon bank|boost bank|kaf digital|ryt bank/', $source) === 1;
        return [
            'amount' => isset($reading['amount_sen']) ? number_format($reading['amount_sen'] / 100, 2, '.', '') : null,
            'date' => $reading['date'] ?? null,
            'method' => $digitalBank ? 'Digital Bank' : ($wallet ? 'e-Wallet / Digital Wallet' : 'Bank Transfer'),
            'reference' => ($reading['reference'] ?? null) ? trim((string) $printed['reference']) : null,
        ];
    }
}
