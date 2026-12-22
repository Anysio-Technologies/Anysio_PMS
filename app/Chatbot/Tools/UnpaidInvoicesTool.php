<?php

namespace App\Chatbot\Tools;

use Anysio\Chatbot\Contracts\ShowsCards;
use App\Models\Invoice;

/** Who still owes money: the open invoices of every lease the user may see, oldest due date first. */
class UnpaidInvoicesTool implements ShowsCards
{
    private const LIMIT = 10;

    public function __construct(private ChatbotRecords $records) {}

    public function name(): string
    {
        return 'unpaid_invoices';
    }

    public function description(): string
    {
        return 'Who still owes money, over all leases the user may see: how many invoices are open, how many tenants, the total owed, '
            .'and the '.self::LIMIT.' with the oldest due date. Use it for questions such as "who has not paid rent". '
            .'For one named tenant use lease_balance.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'late_only' => ['type' => 'boolean', 'description' => 'Only invoices whose due date has passed. Leave out for everything not paid yet.'],
            'type' => ['type' => 'string', 'enum' => ['rent', 'deposit', 'water', 'manual'], 'description' => 'Only this type. Set it when the user asks about e.g. rent.'],
        ]];
    }

    public function run(array $input, array $context): array|string
    {
        if (!$this->records->maySeeInvoices()) return ChatbotRecords::NO_INVOICE_ACCESS;

        $type = (string) ($input['type'] ?? '');
        $lateOnly = filter_var($input['late_only'] ?? false, FILTER_VALIDATE_BOOL);
        $open = $this->records->invoices()->whereNotNull('lease_id')
            ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIAL, Invoice::STATUS_OVERDUE])
            ->where('amount_balance', '>', 0)
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->when($lateOnly, fn ($query) => $query->whereDate('due_date', '<', today()));

        $count = (clone $open)->count();
        if ($count === 0) return 'No open invoice'.($type !== '' ? ' of type '.$type : '').($lateOnly ? ' past its due date' : '').' that this user may see.';

        $total = (int) (clone $open)->sum('amount_balance');
        $tenants = $this->records->leases()->whereIn('leases.id', (clone $open)->select('lease_id'))->distinct()->count('tenant_id');
        $invoices = $open->orderBy('due_date')->orderBy('id')->limit(self::LIMIT)->get();
        $leases = $this->records->leases()->with(['tenant.user', 'leasable'])->whereIn('leases.id', $invoices->pluck('lease_id'))->get()->keyBy('id');

        return [
            'today' => today()->format('Y-m-d'),
            'open_invoices' => $count,
            'tenants' => $tenants,
            'total_owed' => ChatbotRecords::money($total),
            'shown' => $invoices->map(fn ($invoice) => [
                'invoice_no' => $invoice->invoice_no,
                'tenant' => $leases[$invoice->lease_id]?->tenant?->user?->name,
                'place' => $leases[$invoice->lease_id]?->leasable_name,
                'type' => $invoice->type,
                'due_date' => $invoice->due_date?->format('Y-m-d'),
                'days_late' => ChatbotRecords::daysLate($invoice),
                'balance' => ChatbotRecords::money($invoice->amount_balance),
            ])->all(),
        ];
    }

    public function cards(array $result): array
    {
        return array_map(fn ($row) => ChatbotRecords::invoiceCard($row, $row['tenant'], $row['place']), $result['shown']);
    }
}
