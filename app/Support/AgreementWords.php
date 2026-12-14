<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Plain-English wording used by agreement templates: money in words
 * ("Ringgit Malaysia Eight Hundred Only") and tenancy terms ("One (1) Year").
 * Written without the intl extension so it works on every server.
 */
class AgreementWords
{
    private const ONES = ['Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = [2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty', 6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'];

    private const SCALES = [1_000_000_000 => 'Billion', 1_000_000 => 'Million', 1_000 => 'Thousand'];

    public static function number(int $number): string
    {
        if ($number < 0) {
            return 'Minus '.self::number(-$number);
        }
        if ($number < 20) {
            return self::ONES[$number];
        }
        if ($number < 100) {
            $ones = $number % 10;

            return self::TENS[intdiv($number, 10)].($ones ? '-'.self::ONES[$ones] : '');
        }
        if ($number < 1000) {
            $rest = $number % 100;

            return self::ONES[intdiv($number, 100)].' Hundred'.($rest ? ' '.self::number($rest) : '');
        }
        foreach (self::SCALES as $scale => $label) {
            if ($number >= $scale) {
                $rest = $number % $scale;

                return self::number(intdiv($number, $scale)).' '.$label.($rest ? ' '.self::number($rest) : '');
            }
        }

        return (string) $number;
    }

    /** 80000 => "Ringgit Malaysia Eight Hundred Only"; 80050 => "... Eight Hundred And Sen Fifty Only". */
    public static function ringgit(int $cents): string
    {
        $ringgit = intdiv(abs($cents), 100);
        $sen = abs($cents) % 100;
        $words = 'Ringgit Malaysia '.self::number($ringgit);
        if ($sen > 0) {
            $words .= ' And Sen '.self::number($sen);
        }

        return ($cents < 0 ? 'Minus ' : '').$words.' Only';
    }

    /**
     * Read an amount the agreement variables print ("2,800.00"). Anything else
     * (blank, "Not recorded", "800.00 (yearly)") is not one amount: null.
     */
    public static function centsFromAmount(mixed $amount): ?int
    {
        if (is_int($amount)) {
            return $amount * 100;
        }
        $amount = trim((string) $amount);
        if (!preg_match('/^\d{1,3}(?:,?\d{3})*(?:\.(\d{1,2}))?$/D', $amount, $match)) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', str_replace(',', '', $amount), 2), 2, '0');

        return ((int) $whole) * 100 + (int) str_pad($fraction, 2, '0');
    }

    /**
     * Tenancy length from the first to the last day (both included):
     * "One (1) Year", "One (1) Year And Six (6) Months", "Fourteen (14) Days".
     */
    public static function term(mixed $startDate, mixed $endDate): ?string
    {
        $start = self::date($startDate);
        $end = self::date($endDate);
        if (!$start || !$end || $end->lt($start)) {
            return null;
        }
        $after = $end->copy()->addDay();
        $months = 0;
        while ($start->copy()->addMonthsNoOverflow($months + 1)->lte($after)) {
            $months++;
        }
        if ($months > 0 && $start->copy()->addMonthsNoOverflow($months)->equalTo($after)) {
            $years = intdiv($months, 12);
            $parts = array_filter([
                $years ? self::count($years, 'Year') : null,
                $months % 12 ? self::count($months % 12, 'Month') : null,
            ]);

            return implode(' And ', $parts);
        }

        return self::count((int) $start->diffInDays($after), 'Day');
    }

    /** "dS F Y", e.g. 31st October 2027, from a Carbon date, Y-m-d or d/m/Y. */
    public static function longDate(mixed $value): ?string
    {
        return self::date($value)?->format('dS F Y');
    }

    public static function date(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }
        if (!is_string($value)) {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            } catch (\InvalidArgumentException) {
                // Try the next supported format.
            }
        }

        return null;
    }

    private static function count(int $number, string $unit): string
    {
        return self::number($number).' ('.$number.') '.$unit.($number === 1 ? '' : 's');
    }
}
