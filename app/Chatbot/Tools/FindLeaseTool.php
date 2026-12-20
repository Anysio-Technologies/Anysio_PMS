<?php

namespace App\Chatbot\Tools;

use Anysio\Chatbot\Contracts\Tool;
use App\Models\{Property, Room, Unit};
use App\Services\LeasableDisplayService;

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

        // Searched in the database over every lease the user may see (no cap on how many there are).
        $like = '%'.addcslashes($query, '%_\\').'%';
        $byInvoice = $this->records->invoices()->whereRaw('UPPER(invoice_no) = ?', [mb_strtoupper($query)])->whereNotNull('lease_id')->select('lease_id');

        $matches = $this->records->leases()->with(['tenant.user', 'leasable'])
            ->where(fn ($leases) => $leases->whereIn('leases.id', $byInvoice)
                ->orWhereHas('tenant.user', fn ($user) => $user->whereRaw('LOWER(name) LIKE ?', [$like]))
                ->orWhereHasMorph('leasable', [Property::class, Unit::class, Room::class], fn ($place, $type) => $place
                    ->whereRaw('LOWER('.LeasableDisplayService::nameColumn(LeasableDisplayService::placeType(new $type)).') LIKE ?', [$like])))
            ->latest('start_date')
            ->limit(5)
            ->get()
            ->map(fn ($lease) => ChatbotRecords::leaseSummary($lease))
            ->values()
            ->all();

        return $matches === [] ? 'No lease this user may see matches "'.$query.'".' : ['matches' => $matches];
    }
}
