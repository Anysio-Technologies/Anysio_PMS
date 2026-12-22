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
            .'if they are different tenants or places, ask the user which one; for one tenant\'s renewed terms, follow the note.';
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
        if (!$this->records->maySeeLeases()) return ChatbotRecords::refusal(ChatbotRecords::NO_LEASE_ACCESS);

        $query = mb_strtolower(trim((string) ($input['query'] ?? '')));
        if (mb_strlen($query) < 2) return 'Give at least 2 characters to search for.';

        // Searched in the database over every lease the user may see (no cap on how many there are).
        $contains = fn (string $text) => '%'.addcslashes($text, '%_\\').'%';
        $like = $contains($query);
        // "kumar raju" finds Kumar a/l Raju, and "L5" the place L-5.
        $words = array_slice(preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY), 0, 8);
        $plain = preg_replace('/[\s\-\/.,#]+/u', '', $query);
        $byInvoice = $this->records->invoices()->whereRaw('UPPER(invoice_no) = ?', [mb_strtoupper($query)])->whereNotNull('lease_id')->select('lease_id');

        $matches = $this->records->leases()->with(['tenant.user', 'leasable'])
            ->where(fn ($leases) => $leases->whereIn('leases.id', $byInvoice)
                ->orWhereHas('tenant.user', function ($user) use ($words, $contains) {
                    foreach ($words as $word) $user->whereRaw('LOWER(name) LIKE ?', [$contains($word)]);
                })
                ->orWhereHasMorph('leasable', [Property::class, Unit::class, Room::class], function ($place, $type) use ($like, $plain) {
                    $column = LeasableDisplayService::nameColumn(LeasableDisplayService::placeType(new $type));
                    $place->where(fn ($name) => $name->whereRaw('LOWER('.$column.') LIKE ?', [$like])
                        ->when($plain !== '', fn ($same) => $same->orWhereRaw(
                            "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(".$column."), ' ', ''), '-', ''), '/', ''), '.', ''), ',', ''), '#', '') = ?", [$plain])));
                }))
            ->latest('start_date')
            ->limit(5)
            ->get()
            ->map(fn ($lease) => ChatbotRecords::leaseSummary($lease))
            ->values()
            ->all();

        if ($matches === []) {
            $similar = $this->similar($query);

            return 'No lease this user may see matches "'.$query.'".'.($similar === [] ? ''
                : ' Written almost the same: '.implode('; ', $similar).'. Ask the user if they mean one of these; do not take it for granted.');
        }

        // A renewed lease shows up once per term: that is one tenancy, not a choice for the user.
        $sameTenancy = count($matches) > 1 && count(array_unique(array_map(fn ($match) => $match['tenant'].'|'.$match['place'], $matches))) === 1
            && count(array_filter($matches, fn ($match) => $match['is_current_term'])) === 1;

        return ['matches' => $matches] + ($sameTenancy
            ? ['note' => 'These are terms of one renewed tenancy. Do not ask which one: use the lease with is_current_term true, unless the user asked about an earlier term. Its deposit lookup already includes the earlier terms.']
            : []);
    }

    /**
     * Tenants and places of leases the user may see that are written almost like the query: "hasan" for Hassan.
     *
     * @return list<string>
     */
    private function similar(string $query): array
    {
        $letters = fn (string $text) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($text));
        $words = preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY);
        $close = function (string $word, string $other): bool {
            $allowed = strlen($word) >= 8 ? 2 : (strlen($word) >= 4 ? 1 : 0);

            return $word === $other || ($allowed && max(strlen($word), strlen($other)) < 100 && !preg_match('/\d/', $word) && levenshtein($word, $other) <= $allowed);
        };

        $found = [];
        foreach ($this->records->leases()->with(['tenant.user', 'leasable'])->orderByDesc('is_current')->latest('start_date')->limit(1000)->get() as $lease) {
            foreach ([$lease->tenant?->user?->name, $lease->leasable_name] as $name) {
                if (!$name || isset($found[$name])) continue;
                $parts = array_map($letters, preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY));
                $all = array_filter($words, fn ($word) => array_filter($parts, fn ($part) => $close($letters($word), $part)) === []) === [];
                if ($all || ($letters($query) !== '' && $close($letters($query), $letters($name)))) $found[$name] = true;
            }
            if (count($found) >= 5) break;
        }

        return array_map('strval', array_keys($found));
    }
}
