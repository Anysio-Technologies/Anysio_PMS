<?php

namespace App\Services\SmartScan;

use Illuminate\Support\Collection;

/**
 * Finds the meter a photo belongs to by the serial number read from it. The model sometimes adds or drops one 0 in a
 * long run of zeros, so a number one character away still matches, but only when exactly one meter is that close.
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
        $near = $numbers->filter(fn ($n) => levenshtein($n, $serial) === 1);
        return $near->count() === 1 ? $near->keys()->first() : null;
    }
}
