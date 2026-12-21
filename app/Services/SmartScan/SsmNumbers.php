<?php

namespace App\Services\SmartScan;

/**
 * Splits an SSM registration number as printed into the new 12-digit number and the old one. Done in code, not by the
 * model: the model copies what is printed, and these rules decide which part is which.
 */
final class SsmNumbers
{
    /**
     * "202001012345 (1234567-A)" -> new 202001012345, old 1234567-A; "1234567-A" -> old only; "JM0912345-X" -> old only.
     * A number that has an unreadable character keeps its [?] so the caller can leave it out.
     *
     * @return array{new: ?string, old: ?string}
     */
    public static function split(string $printed): array
    {
        $printed = strtoupper(trim($printed));
        $new = null;
        // New numbers since 2019: year (19xx/20xx), 2-digit entity type, 6 digits. Spaces or dashes inside are dropped.
        if (preg_match('/(?<![A-Z0-9])((?:19|20)\d{2})[\s-]?(\d{2})[\s-]?(\d{6})(?![A-Z0-9])/', $printed, $m)) {
            $new = $m[1].$m[2].$m[3];
            $printed = str_replace($m[0], ' ', $printed);
        } elseif (preg_match('/(?<![A-Z0-9])[0-9\[\]?\s-]{12,16}(?![A-Z0-9])/', $printed, $m)
            && str_contains($m[0], '[?]') && strlen(preg_replace('/\D/', '', $m[0])) >= 8) {
            $new = preg_replace('/[\s-]/', '', $m[0]);
            $printed = str_replace($m[0], ' ', $printed);
        }

        // What is left is the old number, without its brackets: "1234567-A", "JM0912345-X", "LLP0012345-LGN".
        $old = trim(preg_replace('/\s+/', ' ', str_replace(['(', ')'], ' ', $printed)), " ,;-");
        $old = preg_replace('/\s*-\s*/', '-', $old);

        return ['new' => $new, 'old' => preg_match('/[A-Z0-9]/', $old) ? $old : null];
    }
}
