<?php

namespace App\Chatbot\Tools;

use Anysio\Chatbot\Contracts\Tool;
use App\Models\Invoice;

class FindLeaseTool implements Tool
{
    public function __construct(private ChatbotRecords $records) {}

    public function name(): string
    {
        return 'find_lease';
    }

    public function description(): string
    {
        return 'Find leases the user may see by tenant name, place (property, unit or room) or invoice number. '
            .'Use it when the user names a tenant or place but the page gives no lease_id. Returns up to 5 matches; '
            .'if several match, ask the user which one.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['query' => ['type' => 'string', 'description' => 'Tenant name, place name or invoice number, e.g. "Ali", "PV12", "INV00785".']],
            'required' => ['query'],
        ];
    }

    public function run(array $input, array $context): array|string
    {
        $query = mb_strtolower(trim((string) ($input['query'] ?? '')));
        if (mb_strlen($query) < 2) return 'Give at least 2 characters to search for.';

        $byInvoice = $this->records->invoices()->where('invoice_no', $query)->whereNotNull('lease_id')->pluck('lease_id');
        $matches = $this->records->leases()->with(['tenant.user', 'leasable'])->latest('start_date')->limit(500)->get()
            ->filter(fn ($lease) => $byInvoice->contains($lease->id)
                || str_contains(mb_strtolower((string) $lease->tenant?->user?->name), $query)
                || str_contains(mb_strtolower((string) $lease->leasable_name), $query))
            ->take(5)
            ->map(fn ($lease) => ChatbotRecords::leaseSummary($lease))
            ->values()
            ->all();

        return $matches === [] ? 'No lease this user may see matches "'.$query.'".' : ['matches' => $matches];
    }
}
