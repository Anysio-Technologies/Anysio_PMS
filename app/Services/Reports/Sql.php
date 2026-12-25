<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;

/** The few SQL functions that MariaDB and the SQLite test database write differently. */
final class Sql
{
    public static function isSqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }

    public static function concat(string ...$parts): string
    {
        return self::isSqlite() ? '('.implode(' || ', $parts).')' : 'CONCAT('.implode(', ', $parts).')';
    }

    /** Whole days from one date to another. */
    public static function daysBetween(string $from, string $to): string
    {
        return self::isSqlite()
            ? "CAST(julianday(date($to)) - julianday(date($from)) AS INTEGER)"
            : "DATEDIFF($to, $from)";
    }

    public static function text(string $value): string
    {
        return DB::connection()->getPdo()->quote($value);
    }

    /**
     * Stored values as the labels people read: ['Paid' => ['paid'], ...]. Values that are not on the
     * list keep a readable form of their own, so a new kind of record never disappears from a total.
     */
    public static function labels(string $column, array $labels): string
    {
        $cases = '';
        foreach ($labels as $label => $values) {
            $cases .= " WHEN LOWER($column) IN (".implode(', ', array_map(self::text(...), $values)).') THEN '.self::text($label);
        }

        return "CASE{$cases} ELSE REPLACE(COALESCE($column, ''), '_', ' ') END";
    }
}
