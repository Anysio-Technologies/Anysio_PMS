<?php

namespace App\Services;

use App\Models\{Invoice, Payment, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class PaymentService
{
    public function __construct(
        protected FileService $fileService,
        protected PaymentProcessor $paymentProcessor,
    ) {}

    /**
     * Tenant submits payment receipt.
     */
    public function submitReceipt(Invoice $invoice, User $user, array $data): Payment {
        return DB::transaction(function () use ($invoice, $user, $data) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->context === 'subscription') {
                abort_unless($invoice->user_id === get_effective_user()?->id, 403);
                if ($invoice->amount_balance <= 0 || $invoice->isVoid()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'invoice' => 'This subscription invoice is already settled or void.',
                    ]);
                }
            } else {
                // A tenant may only send proof for an invoice of their own lease that still has a balance.
                abort_unless($invoice->lease_id && $invoice->lease?->tenant?->user_id === $user->id, 403);
                if ($invoice->amount_balance <= 0 || $invoice->isVoid()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'attachment' => 'This invoice is already paid or void.',
                    ]);
                }
            }
            // One proof waits for review at a time.
            if (Payment::where('invoice_id', $invoice->id)->where('status', 'pending')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'attachment' => 'A payment proof for this invoice is already waiting for review.',
                ]);
            }

            $receiptPath = $this->fileService->upload(
                $data['attachment'],
                $user->id,
                'user_receipt'
            );

            return Payment::create([
                'invoice_id'      => $invoice->id,
                'submitted_by'    => $user->id,
                'receipt_path'    => $receiptPath,
                'transaction_ref' => $data['transaction_ref'] ?? null,
                'status'          => 'pending',
            ]);
        });
    }

    /** The landlord turns down a waiting proof; the tenant sees the reason and may upload again. */
    public function reject(Payment $payment, User $reviewer, string $reason): Payment
    {
        $payment->update(['status' => 'rejected', 'rejection_reason' => $reason,
            'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
        return $payment;
    }

    /** A payment was recorded on the invoice: its waiting proof is confirmed. */
    public function approvePending(Invoice $invoice, ?User $reviewer): void
    {
        Payment::where('invoice_id', $invoice->id)->where('status', 'pending')->get()
            ->each->update(['status' => 'approved', 'reviewed_by' => $reviewer?->id, 'reviewed_at' => now()]);
    }
}
