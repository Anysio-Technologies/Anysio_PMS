<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/** The date choices of a report. Except "between", they move along with today's date. */
final class DatePeriod
{
    public const BETWEEN = 'between';

    public const LABELS = [
        'this' => 'This month',
        'last' => 'Last month',
        'last3' => 'Last 3 months',
        'year' => 'This year',
        'next3' => 'Next 3 months',
        self::BETWEEN => 'Between two dates',
    ];

    /** @return array{0: ?string, 1: ?string} first and last day, both included */
    public static function range(string $period, ?string $from = null, ?string $to = null): array
    {
        $today = CarbonImmutable::today();
        [$first, $last] = match ($period) {
            'this' => [$today->startOfMonth(), $today->endOfMonth()],
            'last' => [$today->startOfMonth()->subMonth(), $today->startOfMonth()->subDay()],
            'last3' => [$today->startOfMonth()->subMonths(2), $today->endOfMonth()],
            'year' => [$today->startOfYear(), $today->endOfYear()],
            'next3' => [$today, $today->addMonthsNoOverflow(3)],
            default => [$from ? CarbonImmutable::parse($from) : null, $to ? CarbonImmutable::parse($to) : null],
        };

        return [$first?->toDateString(), $last?->toDateString()];
    }

    public static function describe(string $period, ?string $from = null, ?string $to = null): string
    {
        [$first, $last] = array_map(fn ($day) => $day ? CarbonImmutable::parse($day)->format('d/m/Y') : null, self::range($period, $from, $to));

        return match (true) {
            $first && $last => "$first to $last",
            (bool) $first => "from $first",
            (bool) $last => "up to $last",
            default => 'all dates',
        };
    }
}
