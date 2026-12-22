<?php

namespace App\Chatbot\Tools;

use Anysio\Chatbot\Contracts\Tool;
use App\Enums\RefundStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Refund;
use Illuminate\Support\Facades\Gate;

/** Read-only version of the checks in InvoiceController::void and InvoiceService::voidInvoice. */
class InvoiceVoidCheckTool implements Tool
{
    public function __construct(private ChatbotRecords $records) {}

    public function name(): string
    {
        return 'invoice_void_check';
    }

    public function description(): string
    {
        return 'Check whether an invoice can be voided now and by this user: its status and payments, what blocks voiding '
            .'(e.g. a check-out refund in progress), what voiding does, and the reason rule. Also says how unpaid invoices '
            .'are handled at check out. It never voids anything. Leave invoice_no out to use the invoice on the user\'s page.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['invoice_no' => ['type' => 'string', 'description' => 'e.g. INV00785']]];
    }

    public function run(array $input, array $context): array|string
    {
        $invoice = $this->records->invoice($input, $context);
        if (!$invoice) return ChatbotRecords::refusal(ChatbotRecords::DENIED);

        $status = strtolower((string) $invoice->status);
        if ($status === Invoice::STATUS_VOID) {
            return [
                'invoice_no' => $invoice->invoice_no,
                'type' => $invoice->type,
                'status' => $status,
                'total' => ChatbotRecords::money($invoice->total_amount),
                'can_be_voided_now' => false,
                'blockers' => ['The invoice is already void. It cannot be voided again, and voiding cannot be undone.'],
                'next_step' => 'Nothing to do. It is not owed. If an invoice is still needed, create a new one.',
            ];
        }
        $blockers = [];
        if (!in_array($status, ['unpaid', 'partial', 'paid', 'overdue'], true)) {
            $blockers[] = 'The invoice is already void or cannot be voided (status: '.$status.').';
        }
        foreach ($this->activeRefunds($invoice) as $refund) {
            $message = match ($refund->status) {
                RefundStatus::PENDING => 'The check-out refund is Pending: return it to Draft first.',
                RefundStatus::APPROVED => 'The check-out refund is Approved: revoke the approval first.',
                RefundStatus::PROCESSING => 'The refund payout is processing; financial changes are locked.',
                RefundStatus::PAID => $invoice->settlement_refund_id === $refund->id ? null
                    : 'It belongs to a completed refund: record an approved adjustment instead of voiding.',
                default => null,
            };
            if ($message) $blockers[] = $message;
        }

        $isTenant = Gate::allows('is-tenant') && Gate::denies('super-admin');
        $needsAdjustmentRight = (bool) $invoice->settlement_refund_id;
        $mayVoid = !$isTenant && (Gate::allows('super-admin') || (Gate::allows('invoice.void')
            && (!$needsAdjustmentRight || Gate::allows('leases.create refund adjustment'))));

        return [
            'invoice_no' => $invoice->invoice_no,
            'type' => $invoice->type,
            'status' => $status,
            'total' => ChatbotRecords::money($invoice->total_amount),
            'paid' => ChatbotRecords::money($invoice->amount_paid),
            'balance' => ChatbotRecords::money($invoice->amount_balance),
            'due_date' => $invoice->due_date?->format('Y-m-d'),
            'is_post_refund_adjustment' => $needsAdjustmentRight,
            'can_be_voided_now' => $blockers === [],
            'blockers' => $blockers ?: 'None.',
            'this_user_may_void' => $isTenant ? 'No: tenants cannot void invoices; the property manager can.' : $mayVoid,
            'permission_needed' => 'invoice.void'.($needsAdjustmentRight ? ' and leases.create refund adjustment' : ''),
            'what_voiding_does' => (int) $invoice->amount_paid > 0
                ? 'Marks it void; the '.ChatbotRecords::money($invoice->amount_paid).' already paid goes back to the payer\'s wallet.'
                : 'Marks it void; nothing was paid, so no money moves.',
            'reason_rule' => 'A reason is required. It is free text (no fixed list): write why, e.g. "billed twice" or "wrong amount".',
            'check_out_note' => 'Voiding is not needed to check out: the Check Out refund deducts unpaid invoices from the deposit automatically '
                .'(Unpaid Invoice Auto-Deduction). Void only an invoice that should not exist.',
        ];
    }

    /** Refunds of this lease and its renewals that are open or paid (same set the void guard checks). */
    private function activeRefunds(Invoice $invoice)
    {
        if (!$invoice->lease_id) return collect();

        $ids = [(string) $invoice->lease_id];
        $frontier = $ids;
        while ($frontier !== []) {
            $frontier = Lease::whereIn('parent_lease_id', $frontier)->whereNotIn('id', $ids)->pluck('id')->map(fn ($id) => (string) $id)->all();
            $ids = array_merge($ids, $frontier);
        }

        return Refund::whereIn('lease_id', $ids)
            ->whereIn('status', [RefundStatus::DRAFT, RefundStatus::PENDING, RefundStatus::APPROVED, RefundStatus::PROCESSING, RefundStatus::PAID])
            ->get();
    }
}
