<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Reports\Topics\Topic;
use Illuminate\Validation\ValidationException;

/**
 * What a person chose for a report, checked against the topic's approved list. Every field, rule and chart
 * is matched to that list; anything else is refused with one answer, whether it does not exist or is not
 * allowed for this person, so nobody can find out what is there.
 */
final class ReportDefinition
{
    public const NOT_AVAILABLE = 'Something in this report is not available. Choose from the lists and try again.';

    /** Kinds of chart: what each one needs. split = a second grouping, two = two amounts, one = one amount only. */
    public const CHARTS = [
        'column' => '', 'bar' => '', 'combo' => 'two', 'radar' => '',
        'line' => '', 'area' => '', 'stackarea' => 'split',
        'stackcol' => 'split', 'stackbar' => 'split', 'full' => 'split', 'sunburst' => 'split', 'heat' => 'split',
        'pie' => 'one', 'donut' => 'one', 'rose' => 'one', 'tree' => 'one', 'funnel' => 'one',
    ];

    /** The chart measure that counts rows instead of adding up money. */
    public const COUNT = 'count';

    /** @var array<string, Field> */
    private array $fields;

    /** How many saved columns this person's permissions leave out. */
    public int $hiddenColumns = 0;

    public array $columns = [];
    public ?array $date = null;
    public array $filters = [];
    public ?string $group = null;
    public bool $totalsOnly = false;
    public ?array $sort = null;
    public array $charts = [];

    private function __construct(public readonly Topic $topic, private readonly User $manager)
    {
        $this->fields = $topic->allowedFields($manager);
    }

    /** From a form. Anything that is not on the list is an error. */
    public static function fromInput(Topic $topic, User $manager, array $input): self
    {
        $definition = new self($topic, $manager);
        $definition->read($input);

        return $definition;
    }

    /**
     * A saved report, as this person may see it. Columns and charts that need a permission they do not have are
     * left out. A filter or grouping they may not see cannot be left out, because it would change the figures.
     */
    public static function fromSaved(Topic $topic, User $manager, array $saved): self
    {
        $definition = new self($topic, $manager);
        $can = fn ($code) => $code === null || $code === '' || isset($definition->fields[$code]);
        $columns = array_values(array_filter($saved['columns'] ?? [], $can));
        $definition->hiddenColumns = count($saved['columns'] ?? []) - count($columns);
        $saved['columns'] = $columns;
        $saved['charts'] = array_values(array_filter($saved['charts'] ?? [], fn ($chart) => collect([$chart['by'] ?? null, $chart['split'] ?? null, ...($chart['show'] ?? [])])
            ->every(fn ($code) => $code === self::COUNT || $can($code))));
        if (!$can($saved['sort']['field'] ?? null)) $saved['sort'] = null;
        $definition->read($saved);

        return $definition;
    }

    /** The same report for another period (blank = all dates) or another order, without changing the saved one. */
    public function with(?array $date, ?array $sort): self
    {
        $copy = clone $this;
        if ($date !== null) {
            $copy->date = $this->topic->start()['date'] === null || blank($date['period'] ?? null) ? null
                : $this->readDate(['field' => $this->date['field'] ?? $this->topic->start()['date']['field']] + $date);
        }
        if ($sort !== null) $copy->sort = $this->readSort($sort);

        return $copy;
    }

    /** What is saved: codes only. */
    public function toArray(): array
    {
        return [
            'columns' => $this->columns, 'date' => $this->date, 'filters' => $this->filters, 'group' => $this->group,
            'totals_only' => $this->totalsOnly, 'sort' => $this->sort, 'charts' => $this->charts,
        ];
    }

    public function field(string $code): Field
    {
        return $this->fields[$code] ?? throw self::refused();
    }

    /** @return array<int, Field> */
    public function columnFields(): array
    {
        return array_map(fn (string $code) => $this->field($code), $this->columns);
    }

    /** The field the date choice works on, also when the report shows all dates. */
    public function dateField(): ?Field
    {
        $start = $this->topic->start()['date'];

        return $start ? $this->field($this->date['field'] ?? $start['field']) : null;
    }

    /** The date and filters in words, for the page and the printed report. */
    public function describeDate(): ?string
    {
        return $this->date ? $this->field($this->date['field'])->label.': '.DatePeriod::describe($this->date['period'], $this->date['from'], $this->date['to']) : null;
    }

    public function describeFilters(): array
    {
        return array_map(function (array $filter) {
            $field = $this->field($filter['field']);
            $rule = $filter['op'] === 'is' ? '' : Field::RULES[$field->type][$filter['op']].' ';

            $value = $field->type === 'money' ? number_format((float) $filter['value'], 2) : $filter['value'];

            return "{$field->label}: {$rule}{$value}";
        }, $this->filters);
    }

    /* ---------------------------------------------------------------- reading */

    private function read(array $input): void
    {
        $columns = self::list($input['columns'] ?? [], config('reports.max_columns'), 'columns');
        $this->columns = array_values(array_unique(array_map(fn ($code) => $this->known($code)->code, $columns)));
        $this->date = filled($input['date']['period'] ?? null) ? $this->readDate($input['date']) : null;
        $this->filters = array_map($this->readFilter(...), self::list($input['filters'] ?? [], config('reports.max_filters'), 'filters'));

        if (filled($input['group'] ?? null)) {
            $group = $this->known($input['group']);
            if (!$group->canGroup()) throw self::refused();
            $this->group = $group->code;
        }
        $this->totalsOnly = $this->group && filter_var($input['totals_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $this->sort = filled($input['sort']['field'] ?? null) ? $this->readSort($input['sort']) : null;
        $this->charts = array_map($this->readChart(...), self::list($input['charts'] ?? [], config('reports.max_charts'), 'charts'));
    }

    private function known(mixed $code): Field
    {
        return is_string($code) && isset($this->fields[$code]) ? $this->fields[$code] : throw self::refused();
    }

    private function readDate(array $input): array
    {
        $field = $this->known($input['field'] ?? null);
        $period = $input['period'] ?? null;
        if (!$field->isDate() || !is_string($period) || !isset(DatePeriod::LABELS[$period])) throw self::refused();

        $between = $period === DatePeriod::BETWEEN;
        [$from, $to] = array_map(fn ($day) => $between && filled($day) ? self::day($day) : null, [$input['from'] ?? null, $input['to'] ?? null]);
        if ($from && $to && $from > $to) throw self::refused('Choose a From date on or before the To date.', 'date');

        return ['field' => $field->code, 'period' => $period, 'from' => $from, 'to' => $to];
    }

    private static function day(mixed $value): string
    {
        $day = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if (!$day || $day->format('Y-m-d') !== $value || $value < '1900-01-01') throw self::refused('Enter a valid date.', 'date');

        return $value;
    }

    private function readFilter(mixed $input): array
    {
        $field = $this->known(is_array($input) ? $input['field'] ?? null : null);
        $rule = $input['op'] ?? null;
        $value = $input['value'] ?? null;
        if ($field->isDate() || !is_string($rule) || !isset(Field::RULES[$field->type][$rule]) || (!is_scalar($value) && $value !== null)) throw self::refused();

        $value = trim((string) $value);
        if ($value === '') throw self::refused("Fill in the filter on {$field->label}, or remove it.", 'filters');
        if (mb_strlen($value) > 150) throw self::refused("The filter on {$field->label} is too long.", 'filters');
        if ($field->isNumeric() && !preg_match('/^-?\d{1,10}(\.\d{1,2})?$/', $value)) throw self::refused("Enter a number for {$field->label}.", 'filters');
        if ($field->choices !== null && !in_array($value, $field->choices, true)) throw self::refused();

        return ['field' => $field->code, 'op' => $rule, 'value' => $value];
    }

    private function readSort(array $input): array
    {
        return ['field' => $this->known($input['field'] ?? null)->code, 'dir' => ($input['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc'];
    }

    private function readChart(mixed $input): array
    {
        $kind = is_array($input) ? $input['kind'] ?? null : null;
        if (!is_string($kind) || !isset(self::CHARTS[$kind]) || !is_array($input['show'] ?? null)) throw self::refused();

        $needs = self::CHARTS[$kind];
        $by = $this->known($input['by'] ?? null);
        $split = filled($input['split'] ?? null) ? $this->known($input['split']) : null;
        $show = array_values(array_unique(array_map(
            fn ($code) => $code === self::COUNT ? self::COUNT : ($this->known($code)->isMoney() ? $code : throw self::refused()), $input['show'])));
        $title = trim((string) (is_scalar($input['title'] ?? '') ? $input['title'] ?? '' : ''));

        if (!$by->canGroup() || ($split && (!$split->canGroup() || $split->isDate() || $split->code === $by->code))) throw self::refused();
        if (!$show) throw self::refused('Choose what each chart shows.', 'charts');
        // Amounts and a count do not share one scale.
        if (count($show) > 1 && in_array(self::COUNT, $show, true)) throw self::refused();
        if ($needs === 'split' && !$split) throw self::refused('Choose what the chart is split by.', 'charts');
        if ($needs === 'two' && count($show) < 2) throw self::refused('Column and line needs two amounts.', 'charts');
        if (($split || $needs === 'one') && count($show) > 1) throw self::refused();
        if (in_array($needs, ['one', 'two'], true) && $split) throw self::refused();
        if (mb_strlen($title) > 60) throw self::refused('A chart title can have 60 characters.', 'charts');

        return ['title' => $title, 'kind' => $kind, 'by' => $by->code, 'split' => $split?->code, 'show' => $show];
    }

    private static function list(mixed $value, int $limit, string $what): array
    {
        if (!is_array($value)) throw self::refused();
        if (count($value) > $limit) throw self::refused("A report can have up to $limit $what.", $what);

        return array_values($value);
    }

    private static function refused(string $message = self::NOT_AVAILABLE, string $key = 'report'): ValidationException
    {
        return ValidationException::withMessages([$key => $message]);
    }
}
