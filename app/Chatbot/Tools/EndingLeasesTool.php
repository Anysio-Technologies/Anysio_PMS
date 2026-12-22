<?php

namespace App\Chatbot\Tools;

use Anysio\Chatbot\Contracts\ShowsCards;
use Carbon\CarbonImmutable;
use Throwable;

/** Running leases whose end date is near, soonest first. */
class EndingLeasesTool implements ShowsCards
{
    private const LIMIT = 10;

    /** How far ahead it looks when no dates are given. */
    public const DAYS = 60;

    /** A lease in one of these is over, whatever its end date. */
    private const OVER = ['cancelled', 'check out', 'refunded', 'renewed'];

    public function __construct(private ChatbotRecords $records) {}

    public function name(): string
    {
        return 'ending_leases';
    }

    public function description(): string
    {
        return 'Running leases that end in a period, soonest first: how many, and the first '.self::LIMIT.'. Without dates: the next '.self::DAYS.' days. '
            .'Also counts leases whose end date has passed but that are not renewed or checked out. Today is '.today()->format('Y-m-d').'.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'from' => ['type' => 'string', 'description' => 'First end date, YYYY-MM-DD. Leave out for today.'],
            'overdue_only' => ['type' => 'boolean', 'description' => 'true for the leases whose end date has passed but that are not renewed or checked out. The dates are then not used.'],
            'to' => ['type' => 'string', 'description' => 'Last end date, YYYY-MM-DD, e.g. the last day of next month. Leave out for '.self::DAYS.' days after "from".'],
        ]];
    }

    public function run(array $input, array $context): array|string
    {
        if (!$this->records->maySeeLeases()) return ChatbotRecords::refusal(ChatbotRecords::NO_LEASE_ACCESS);

        try {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($input['from'] ?? today()->format('Y-m-d')));
            $to = isset($input['to']) ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $input['to']) : $from->addDays(self::DAYS);
        } catch (Throwable) {
            return 'Give the dates as YYYY-MM-DD.';
        }
        if ($to < $from) return 'The last date is before the first.';

        $running = $this->records->leases()->where('is_current', true)->whereRaw('LOWER(TRIM(status)) NOT IN (?, ?, ?, ?)', self::OVER);
        $passed = (clone $running)->whereDate('end_date', '<', today())->count();
        $overdueOnly = filter_var($input['overdue_only'] ?? false, FILTER_VALIDATE_BOOL);
        $ending = $overdueOnly ? $running->whereDate('end_date', '<', today())
            : $running->whereDate('end_date', '>=', $from)->whereDate('end_date', '<=', $to);

        return ($overdueOnly ? [] : [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'leases_ending' => (clone $ending)->count(),
        ]) + [
            'end_date_passed_but_not_renewed_or_checked_out' => $passed,
            'shown' => $ending->with(['tenant.user', 'leasable'])->orderBy('end_date')->orderBy('leases.id')->limit(self::LIMIT)->get()
                ->map(fn ($lease) => ChatbotRecords::leaseSummary($lease) + ['days_left' => (int) today()->diffInDays($lease->end_date, false)])->all(),
        ];
    }

    public function cards(array $result): array
    {
        return array_map(fn ($row) => [
            'title' => $row['tenant'] ?? 'No tenant name',
            'subtitle' => $row['place'],
            'value' => CarbonImmutable::parse($row['end_date'])->format('j M Y'),
            'note' => match (true) {
                $row['days_left'] > 0 => $row['days_left'].' '.str('day')->plural($row['days_left']).' left',
                $row['days_left'] === 0 => 'Ends today',
                default => 'Ended '.abs($row['days_left']).' '.str('day')->plural(abs($row['days_left'])).' ago',
            },
            'alert' => $row['days_left'] <= 14,
            'url' => ChatbotRecords::leaseUrl($row['lease_id']),
            'button' => 'Open lease',
        ], $result['shown']);
    }
}
