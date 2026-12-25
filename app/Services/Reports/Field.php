<?php

namespace App\Services\Reports;

/**
 * One thing a person may pick for a report. Only the code and the label ever leave the server;
 * $sql stays here.
 */
final class Field
{
    public const TEXT = 'text';
    public const CHOICE = 'choice';
    public const MONEY = 'money';   // cents
    public const NUMBER = 'number';
    public const DATE = 'date';
    public const MONTH = 'month';

    public const RULES = [
        self::TEXT => ['has' => 'contains', 'is' => 'is exactly'],
        self::CHOICE => ['is' => 'is', 'not' => 'is not'],
        self::MONEY => ['gt' => 'more than', 'lt' => 'less than'],
        self::NUMBER => ['gt' => 'more than', 'lt' => 'less than'],
        self::DATE => [],
        self::MONTH => [],
    ];

    /**
     * @param  array<int, string>|null  $choices  fixed answers; null = read them from the company's own records
     * @param  string|null  $groupBy  what to group by when the shown text alone can mean two different things
     * @param  bool  $groups  a text field with few enough values to group by (a choice or date always can)
     */
    public function __construct(
        public readonly string $code,
        public readonly string $label,
        public readonly string $type,
        public readonly string $section,
        public readonly string $sql,
        public readonly ?string $permission = null,
        public readonly ?array $choices = null,
        public readonly bool $groups = false,
        public readonly bool $badge = false,
        private readonly ?string $groupBy = null,
    ) {}

    public function isDate(): bool
    {
        return $this->type === self::DATE || $this->type === self::MONTH;
    }

    public function isMoney(): bool
    {
        return $this->type === self::MONEY;
    }

    public function isNumeric(): bool
    {
        return $this->isMoney() || $this->type === self::NUMBER;
    }

    public function canGroup(): bool
    {
        return $this->groups || $this->type === self::CHOICE || $this->isDate();
    }

    /** The value rows are grouped by: dates by month ("2026-12"), anything else as it is. */
    public function groupSql(): string
    {
        return $this->isDate() ? "COALESCE(SUBSTR({$this->sql}, 1, 7), '')" : 'COALESCE('.($this->groupBy ?? $this->sql).", '')";
    }

    /** Label without the unit, for a chart. */
    public function shortLabel(): string
    {
        return str_replace(' (RM)', '', $this->label);
    }
}
