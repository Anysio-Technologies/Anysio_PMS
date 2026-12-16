<?php

namespace App\Services;

use App\Models\{Invoice, Payment, User};
use App\Services\Hub\HubClient;
use App\Services\Hub\HubException;
use App\Services\Hub\HubMode;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
            }
            // Prevent duplicate pending submission
            $existing = Payment::where('invoice_id', $invoice->id)
                ->where('submitted_by', $user->id)
                ->where('status', 'pending')
                ->first();

            if ($existing) {
                throw new \Exception('You already have a pending payment submission.');
            }

            $paymentId = (string) Str::ulid();
            // The Anysio hub bills subscriptions: the receipt goes there for review first, so a
            // receipt is never left here where nobody can approve it.
            if ($invoice->context === 'subscription' && HubMode::enabled()) {
                $this->sendReceiptToHub($invoice, $paymentId, $data);
            }

            $receiptPath = $this->fileService->upload(
                $data['attachment'],
                $user->id,
                'user_receipt'
            );

            $payment = new Payment([
                'invoice_id'      => $invoice->id,
                'submitted_by'    => $user->id,
                'receipt_path'    => $receiptPath,
                'transaction_ref' => $data['transaction_ref'] ?? null,
                'status'          => 'pending',
            ]);
            $payment->id = $paymentId;
            $payment->save();

            return $payment;
        });
    }

    private function sendReceiptToHub(Invoice $invoice, string $paymentId, array $data): void
    {
        $hubUserId = User::whereKey($invoice->user_id)->value('hub_user_id');
        if (! $hubUserId) {
            throw ValidationException::withMessages([
                'attachment' => 'Your account is not linked to Anysio yet. Sign out, sign in again, then upload your receipt.',
            ]);
        }
        $file = $data['attachment'];
        try {
            app(HubClient::class)->submitPayment($hubUserId, $invoice->id, $paymentId, $file->get(), $file->getClientOriginalName(), $data['transaction_ref'] ?? null);
        } catch (HubException $exception) {
            throw ValidationException::withMessages([
                'attachment' => 'Your receipt could not be sent to Anysio. '.$exception->getMessage(),
            ]);
        }
    }
}
