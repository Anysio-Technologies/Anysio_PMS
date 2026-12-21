<?php

namespace App\Services\SmartScan;

use Illuminate\Support\Collection;

/**
 * Finds the meter a photo belongs to by the serial number read from it. The model sometimes adds or drops a character,
 * mostly a 0 in a long run of zeros or a repeated digit, so a number with one character more or less still matches, but
 * only when exactly one meter is that close. A changed character does not: meters in one building are often numbered
 * one digit apart, so 240600267 is another meter than 240600263.
 */
final class MeterMatcher
{
    /** @param  Collection<int, \App\Models\UtilityService>  $services */
    public static function match(string $serial, Collection $services): ?string
    {
        $serial = MeterReading::plainSerial($serial);
        if (strlen($serial) < 4) return null;
        $numbers = $services->mapWithKeys(fn ($s) => [$s->id => MeterReading::plainSerial($s->meter_number)])->filter(fn ($n) => strlen($n) >= 4);
        $exact = $numbers->filter(fn ($n) => $n === $serial);
        if ($exact->count() === 1) return $exact->keys()->first();
        if ($exact->count() > 1) return null;
        $near = $numbers->filter(fn ($n) => self::oneExtraCharacter($n, $serial));
        return $near->count() === 1 ? $near->keys()->first() : null;
    }

    /** The one meter with exactly this number, for a row without a number: a near number may just be this row's own meter. */
    public static function exact(string $serial, Collection $services): ?string
    {
        $serial = MeterReading::plainSerial($serial);
        if (strlen($serial) < 4) return null;
        $exact = $services->filter(fn ($s) => MeterReading::plainSerial($s->meter_number) === $serial);
        return $exact->count() === 1 ? $exact->first()->id : null;
    }

    /** True when taking one character out of the longer number gives the shorter one. */
    private static function oneExtraCharacter(string $a, string $b): bool
    {
        [$long, $short] = strlen($a) > strlen($b) ? [$a, $b] : [$b, $a];
        if (strlen($long) !== strlen($short) + 1) return false;
        for ($i = 0; $i < strlen($long); $i++) {
            if (substr($long, 0, $i).substr($long, $i + 1) === $short) return true;
        }
        return false;
    }
}
