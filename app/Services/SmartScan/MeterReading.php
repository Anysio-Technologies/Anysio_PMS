<?php

namespace App\Services\SmartScan;

/** Turns what the model wrote into plain values. A hidden digit stays "?", so the reading has no value and a person types it. */
final class MeterReading
{
    public static function from(array $read): array
    {
        $black = preg_replace('/[^0-9?]/', '', (string) ($read['black_digits'] ?? ''));
        $red = preg_replace('/[^0-9?]/', '', (string) ($read['red_digits'] ?? ''));
        // Readings are kept to 3 decimal places, so a hidden 4th red wheel (tenths of a litre) does not matter.
        $known = $black !== '' && !str_contains($black.substr($red, 0, 3), '?');
        return [
            'black' => $black, 'red' => $red,
            'serial' => self::serial($read['serial_number'] ?? ''),
            'unclear' => trim((string) ($read['unclear'] ?? '')),
            'confidence' => ($read['confidence'] ?? 'low') === 'high' ? 'high' : 'low',
            'value' => $known ? self::value($black, $red) : null,
            'wheels' => [strlen($black), strlen($red)],
        ];
    }

    /** The number printed on the meter, or empty when the model wrote a sentence instead (for example that it saw no meter). */
    public static function serial(?string $serial): string
    {
        $serial = trim((string) $serial);
        $plain = self::plainSerial($serial);
        return strlen($plain) <= 25 && preg_match('/[0-9]/', $plain) ? $serial : '';
    }

    public static function value(string $black, string $red): string
    {
        $whole = ltrim($black, '0') ?: '0';
        return $whole.'.'.str_pad(substr($red, 0, 3), 3, '0');
    }

    /** Serial numbers as printed, without spaces or dashes, in capitals. */
    public static function plainSerial(?string $serial): string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $serial));
    }
}
