<?php

namespace App\Services\SmartScan;

use App\Models\Setting;
use App\Models\User;

/**
 * Settings > Utility > Meter Reading Format: which part of the number on a meter photo Smart Scan keeps.
 * Some accounts record only the last few whole digits (a photo showing 1234.902 is recorded as 234), so the reading
 * matches the numbers they already keep. The digits read from the photo are always stored as they are; the format only
 * shapes the reading filled in for a person to check.
 */
final class ReadingFormat
{
    public const KEY = 'meter_reading_format';

    public const MAX_WHOLE_DIGITS = 9;

    public const MAX_DECIMALS = 3;

    /** Keeps every whole digit and three decimals: how Smart Scan read meters before this setting. */
    public const DEFAULT = ['whole_digits' => null, 'decimals' => self::MAX_DECIMALS];

    /** The account's format, or the default when none is saved. */
    public static function for(?User $manager): array
    {
        if (!$manager) return self::DEFAULT;
        $value = Setting::where('user_id', $manager->id)->where('key', self::KEY)->where('is_active', true)->value('value');
        return self::normalize(is_array($value) ? $value : []);
    }

    public static function save(string $managerId, array $format): void
    {
        Setting::updateOrCreate(['user_id' => $managerId, 'key' => self::KEY],
            ['value' => self::normalize($format), 'is_active' => true]);
    }

    /** whole_digits: 1 to 9 kept from the right, or null for all. decimals: 0 to 3. */
    public static function normalize(array $format): array
    {
        $whole = $format['whole_digits'] ?? null;
        $whole = $whole === null || $whole === '' ? null : max(1, min(self::MAX_WHOLE_DIGITS, (int) $whole));
        $decimals = $format['decimals'] ?? self::MAX_DECIMALS;
        $decimals = $decimals === null || $decimals === '' ? self::MAX_DECIMALS : max(0, min(self::MAX_DECIMALS, (int) $decimals));
        return ['whole_digits' => $whole, 'decimals' => $decimals];
    }

    /**
     * The reading kept from the black (cubic metres) and red (litres) wheels. Decimals are cut, not rounded, the way a
     * meter is read. Null when a kept digit could not be read ("?"); a hidden digit that is dropped does not matter.
     */
    public static function value(string $black, string $red, array $format = self::DEFAULT): ?string
    {
        ['whole_digits' => $whole, 'decimals' => $decimals] = self::normalize($format);
        $black = preg_replace('/[^0-9?]/', '', $black);
        $red = preg_replace('/[^0-9?]/', '', $red);
        if ($black === '') return null;
        $kept = $whole ? substr($black, -$whole) : $black;
        $fraction = $decimals ? str_pad(substr($red, 0, $decimals), $decimals, '0') : '';
        if (str_contains($kept.$fraction, '?')) return null;
        $value = ltrim($kept, '0') ?: '0';
        return $decimals ? $value.'.'.$fraction : $value;
    }

    /** The reading of a stored scan (see MeterReading) in the account's format. */
    public static function ofScan(array $reading, array $format): ?string
    {
        return self::value((string) ($reading['black'] ?? ''), (string) ($reading['red'] ?? ''), $format);
    }
}
