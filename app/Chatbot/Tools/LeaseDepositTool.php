<?php

namespace App\Chatbot\Tools;

use Anysio\Chatbot\Contracts\Tool;
use App\FeeTypeCategory;
use App\Models\Invoice;
use App\Models\LeaseCharge;
use App\Services\RefundService;
use Illuminate\Support\Facades\DB;

class LeaseDepositTool implements Tool
{
    public function __construct(private ChatbotRecords $records, private RefundService $refunds) {}

    public function name(): string
    {
        return 'lease_deposit';
    }

    public function description(): string
    {
        return 'Explain a lease\'s deposit: the "Total Deposit Collected" the Check Out window shows, each deposit charge, '
            .'the invoice lines billed for it and what was paid. Also lists paid deposit lines that are NOT linked to a '
            .'deposit charge (these are not counted). Use for "why is the deposit 0.00" or "how much deposit was collected". '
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

        $terms = ChatbotRecords::withEarlierTerms($lease);
        $termIds = array_map(fn ($term) => (string) $term->id, $terms);
        $charges = LeaseCharge::with('feeType')->whereIn('lease_id', $termIds)->get()
            ->filter(fn ($charge) => $charge->charge_type === LeaseCharge::TYPE_REFUNDABLE
                || $this->category($charge->feeType) === FeeTypeCategory::DEPOSIT->value)
            ->values();

        $lines = fn ($query) => $query->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->whereNull('invoices.deleted_at')
            ->select('invoice_items.id', 'invoice_items.lease_charge_id', 'invoice_items.fee_type_id', 'invoice_items.description',
                'invoice_items.amount', 'invoices.invoice_no', 'invoices.status')
            ->get()
            ->map(fn ($line) => [
                'invoice_no' => $line->invoice_no,
                'invoice_status' => $line->status,
                'line' => $line->description,
                'line_amount' => ChatbotRecords::money($line->amount),
                'payments_allocated_to_line' => ChatbotRecords::money(DB::table('transaction_allocations')->where('invoice_item_id', $line->id)->sum('amount_cents')),
            ])->all();

        $depositCharges = $charges->map(fn ($charge) => [
            'charge' => $charge->description ?: $charge->feeType?->name,
            'amount' => ChatbotRecords::money($charge->amount),
            'lease_term' => (string) $charge->lease_id === (string) $lease->id ? 'this term' : 'earlier term',
            'invoice_lines' => $lines(DB::table('invoice_items')->where('invoice_items.lease_charge_id', $charge->id)) ?: 'No invoice line has been billed for this charge yet.',
        ])->all();

        // Deposit-like lines on this lease's invoices that are not linked to any deposit charge.
        $depositFeeTypes = DB::table('fee_types')->where('category', FeeTypeCategory::DEPOSIT->value)->pluck('id');
        $chargeNames = $charges->map(fn ($c) => mb_strtolower((string) ($c->description ?: $c->feeType?->name)))->filter()->unique();
        $unlinked = collect($lines(DB::table('invoice_items')->whereIn('invoices.lease_id', $termIds)->whereNull('invoice_items.lease_charge_id')
            ->where(fn ($q) => $q->whereIn('invoice_items.fee_type_id', $depositFeeTypes)
                ->orWhereIn(DB::raw('LOWER(invoice_items.description)'), $chargeNames->all() ?: ['__none__'])
                ->orWhere('invoice_items.description', 'like', '%deposit%'))))->all();

        return [
            'lease' => ChatbotRecords::leaseSummary($lease),
            'total_deposit_collected' => ChatbotRecords::money($this->refunds->getDepositCollectedCents($lease)),
            'how_pms_counts_it' => 'Only payments allocated to invoice lines linked to the lease\'s deposit charges, on invoices that are not void, '
                .'across this term and the terms it renewed. Adding or changing a deposit on the lease only creates the charge; '
                .'it counts once an invoice line for that charge is paid.',
            'deposit_charges' => $depositCharges ?: 'This lease has no deposit charge.',
            'deposit_lines_not_linked_to_a_charge' => $unlinked ?: 'None.',
        ];
    }

    private function category($feeType): ?string
    {
        $category = $feeType?->category;

        return $category instanceof \BackedEnum ? $category->value : $category;
    }
}
