<?php

namespace App\Services\SmartScan;

/**
 * Turns values copied from a receipt into ones that can be compared. Done in code, not by the model: the model copies
 * what is printed, and these rules decide what it means (Malaysian dates put the day first).
 */
final class ReceiptValues
{
    /** "RM 1,250.00", "-RM0.70", "MYR 299" -> sen. Anything that is not exactly one amount -> null. */
    public static function sen(?string $text): ?int
    {
        if (! preg_match('/^\s*[-+]?\s*(?:RM|MYR)?\s*[-+]?\s*(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?\s*(?:RM|MYR)?\s*$/i', (string) $text, $m)) {
            return null;
        }

        return (int) str_replace(',', '', $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** "14/12/2026", "2026-12-14", "15 Dec 2026", "12 Mac 2026", "2026年12月14日" -> "2026-12-14". */
    public static function isoDate(?string $text): ?string
    {
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'mac' => 3, 'apr' => 4, 'may' => 5, 'mei' => 5, 'jun' => 6,
            'jul' => 7, 'aug' => 8, 'ogo' => 8, 'sep' => 9, 'oct' => 10, 'okt' => 10, 'nov' => 11, 'dec' => 12, 'dis' => 12];
        // A time may come before the date ("8:20PM Friday, 27 Nov 2026"): drop it first.
        $text = preg_replace('/\d{1,2}:\d{2}(:\d{2})?\s*([ap]\.?m\.?)?/i', ' ', (string) $text);
        $text = preg_replace('/[年月]/u', '-', $text);
        preg_match_all('/\d+|[A-Za-z]+/', $text, $m);
        $numbers = array_values(array_filter($m[0], 'ctype_digit'));
        $words = array_values(array_filter($m[0], fn ($part) => isset($months[strtolower(substr($part, 0, 3))])));

        if (count($words) === 1 && count($numbers) >= 2) {
            $month = $months[strtolower(substr($words[0], 0, 3))];
            [$day, $year] = strlen($numbers[0]) === 4 ? [$numbers[1], $numbers[0]] : [$numbers[0], $numbers[1]];
        } elseif (! $words && count($numbers) >= 3) {
            if (strlen($numbers[0]) === 4) {
                [$year, $month, $day] = $numbers;
            } else {
                [$day, $month, $year] = $numbers;
                if ((int) $month > 12 && (int) $day <= 12) {
                    [$day, $month] = [$month, $day];
                }
            }
        } else {
            return null;
        }
        if (! in_array(strlen($year), [2, 4], true)) {
            return null;
        }
        $year = (int) $year + (strlen($year) === 2 ? 2000 : 0);

        return checkdate((int) $month, (int) $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /** True for a finished transfer, false for a pending or failed one, null when the status is missing or unknown. */
    public static function successful(?string $status): ?bool
    {
        $status = mb_strtolower(trim((string) $status));
        if ($status === '' || str_contains($status, '[?]')) {
            return null;
        }
        if (preg_match('/unsuccess|fail|reject|cancel|declin|denied|pending|process|proses|tidak|gagal|batal|\\bnot\\b|失败|处理中|取消/u', $status)) {
            return false;
        }

        // U000 is DuitNow's code for an accepted transfer; other codes are left for a person.
        return preg_match('/success|complete|approved|done|\\bsent\\b|\\bpaid\\b|transferred|berjaya|selesai|dihantar|debited|didebit|成功|完成|已转账|已付|已扣款|\\bu000\\b/u', $status) ? true : null;
    }

    /**
     * What tells one receipt from another: the transaction reference, or the e-wallet's own long reference when that
     * is the only number printed (a Touch 'n Go DuitNow QR payment). Long wallet references can be misread, so the
     * same file is still the surer match.
     */
    public static function receiptKey(array $reading): ?string
    {
        return ($reading['reference'] ?? null) ?: self::plainReference($reading['printed']['wallet_reference'] ?? null);
    }

    /** A reference without spaces or dashes, upper case, so the same one written two ways compares equal. */
    public static function plainReference(?string $reference): ?string
    {
        $plain = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $reference));

        return $plain === '' || str_contains((string) $reference, '[?]') ? null : $plain;
    }
}
