<?php

namespace App\Chatbot\Tools;

use Anysio\Chatbot\Contracts\ShowsCards;
use App\Models\Invoice;

class LeaseBalanceTool implements ShowsCards
{
    public function __construct(private ChatbotRecords $records) {}

    public function name(): string
    {
        return 'lease_balance';
    }

    public function description(): string
    {
        return 'What is still owed on a lease: every unpaid, partly paid or overdue invoice with its balance, and the total. '
            .'Leave lease_id out to use the lease on the user\'s page.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['lease_id' => ['type' => 'string']]];
    }

    public function run(array $input, array $context): array|string
    {
        $lease = $this->records->lease($input, $context);
        if (!$lease) return ChatbotRecords::refusal(ChatbotRecords::DENIED);
        if (!$this->records->maySeeInvoices()) return ChatbotRecords::refusal(ChatbotRecords::NO_INVOICE_ACCESS);

        $open = $this->records->invoices()->where('lease_id', $lease->id)
            ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIAL, Invoice::STATUS_OVERDUE])
            ->orderBy('due_date')->get();

        return [
            'lease' => ChatbotRecords::leaseSummary($lease),
            'open_invoices' => $open->map(fn ($invoice) => [
                'invoice_no' => $invoice->invoice_no,
                'type' => $invoice->type,
                'status' => $invoice->status,
                'due_date' => $invoice->due_date?->format('Y-m-d'),
                'days_late' => ChatbotRecords::daysLate($invoice),
                'total' => ChatbotRecords::money($invoice->total_amount),
                'paid' => ChatbotRecords::money($invoice->amount_paid),
                'balance' => ChatbotRecords::money($invoice->amount_balance),
            ])->all() ?: 'None: nothing is owed on this lease term.',
            'total_owed' => ChatbotRecords::money($open->sum('amount_balance')),
        ];
    }

    public function cards(array $result): array
    {
        return is_array($result['open_invoices'])
            ? array_map(fn ($invoice) => ChatbotRecords::invoiceCard($invoice, $result['lease']['tenant'], $result['lease']['place']), $result['open_invoices'])
            : [];
    }
}
