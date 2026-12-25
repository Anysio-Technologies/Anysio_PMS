<?php

namespace App\Services\Reports;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\{MariaDbConnection, MySqlConnection, QueryException};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Runs a report and returns finished text: labels, formatted amounts and dates. Reads only.
 * Totals, subtotals and charts are added up by the database over every matching row, not only the page shown.
 */
class ReportRunner
{
    /** Categories a chart shows before the rest become "Other". */
    private const CATEGORIES = 12;
    private const SHARES = 7;
    private const SPLITS = 8;
    /** Above this many months a chart shows years. */
    private const MONTHS = 36;
    private const CHART_ROWS = 20000;

    public function __construct(private readonly ChoiceLists $choices) {}

    /** One page of rows with its subtotals, the grand total and the charts. */
    public function run(ReportDefinition $report, User $manager, int $page = 1, bool $charts = true): array
    {
        return $this->guarded(function () use ($report, $manager, $page, $charts) {
            $perPage = (int) config('reports.rows_per_page');
            $result = $this->table($report, $manager, max(1, $page), $perPage);

            return $result + ['charts' => $charts ? $this->charts($report, $manager) : null];
        });
    }

    /** Every row on one page, for printing. Refused above the limit, so a printed total never misses rows. */
    public function runForPrint(ReportDefinition $report, User $manager, bool $charts): array
    {
        return $this->guarded(function () use ($report, $manager, $charts) {
            $limit = (int) config('reports.print_rows');
            $result = $this->table($report, $manager, 1, $limit);
            if ($result['pages'] > 1) {
                throw ValidationException::withMessages(['report' => 'This report has '.number_format($result['total_lines']).' rows. Up to '.number_format($limit)
                    .' rows can be printed. Choose a shorter date, add a filter or show totals only.']);
            }

            return $result + ['charts' => $charts ? $this->charts($report, $manager) : []];
        });
    }

    /* ------------------------------------------------------------------ rows */

    private function table(ReportDefinition $report, User $manager, int $page, int $perPage): array
    {
        $group = $report->group ? $report->field($report->group) : null;
        $columns = $report->columnFields();
        $money = array_values(array_filter($columns, fn (Field $field) => $field->isMoney()));
        if ($report->totalsOnly && $group) {
            $columns = [$group, ...array_values(array_filter($money, fn (Field $field) => $field->code !== $group->code))];
        }

        $total = $this->sums($report, $manager, $money)->first();
        $count = (int) $total->n;
        $groups = $group ? $this->groups($report, $manager, $group, $money) : collect();
        $lines = $report->totalsOnly ? $groups->count() : $count;
        $pages = max(1, (int) ceil($lines / $perPage));
        $page = min($page, $pages);

        $rows = match (true) {
            !$columns || !$count => [],
            $report->totalsOnly => $groups->forPage($page, $perPage)->map(fn ($row) => [
                'kind' => 'row', 'cells' => [$this->groupLabel($group, $row->g).' ('.number_format($row->n).')', ...$this->moneyCells(array_slice($columns, 1), $row, $money)],
            ])->values()->all(),
            default => $this->rows($report, $manager, $columns, $money, $group, $groups, $page, $perPage),
        };
        if ($rows && $money && $page === $pages) $rows[] = $this->sumRow('total', 'Total', $columns, $total, $money);

        return [
            'columns' => array_map(fn (Field $field) => [
                'code' => $field->code, 'label' => $field->label, 'right' => $field->isNumeric(), 'badge' => $field->badge && !$report->totalsOnly,
            ], $columns),
            'rows' => $rows,
            'count' => $count, 'total_lines' => $lines, 'page' => $page, 'pages' => $pages,
            'sort' => $report->sort, 'hidden_columns' => $report->hiddenColumns,
            'count_label' => number_format($count).' '.($count === 1 ? \Illuminate\Support\Str::singular($report->topic->rowsName()) : $report->topic->rowsName()),
        ];
    }

    private function rows(ReportDefinition $report, User $manager, array $columns, array $money, ?Field $group, Collection $groups, int $page, int $perPage): array
    {
        $query = $this->records($report, $manager);
        foreach ($columns as $index => $field) $query->selectRaw("{$field->sql} as c$index");
        if ($group) $query->selectRaw($group->groupSql().' as g')->orderByRaw($group->groupSql().' '.$this->groupDirection($report));
        if ($report->sort) $query->orderByRaw($report->field($report->sort['field'])->sql.' '.$report->sort['dir']);
        $offset = ($page - 1) * $perPage;
        $records = $query->orderBy($report->topic->orderKey())->offset($offset)->limit($perPage)->get();

        $lines = [];
        $position = $offset;
        // Where each group starts and ends in the whole list, so its heading and subtotal land on the right page.
        $ends = $starts = [];
        $running = 0;
        foreach ($groups as $index => $row) {
            $starts[$index] = $running;
            $ends[$index] = $running += (int) $row->n;
        }
        $current = 0;
        foreach ($records as $record) {
            if ($group) {
                while (isset($ends[$current + 1]) && $position >= $ends[$current]) $current++;
                if ($position === $starts[$current] || $position === $offset) {
                    $lines[] = ['kind' => 'group', 'label' => $this->groupLabel($group, $groups[$current]->g).($position > $starts[$current] ? ' (continued)' : '')];
                }
            }
            $lines[] = ['kind' => 'row', 'cells' => array_map(fn (Field $field, int $index) => $this->format($field, $record->{"c$index"}), $columns, array_keys($columns))];
            $position++;
            if ($group && $money && $position === $ends[$current]) $lines[] = $this->sumRow('subtotal', 'Subtotal', $columns, $groups[$current], $money);
        }

        return $lines;
    }

    /** Count and sums of each group, in the order they are listed. */
    private function groups(ReportDefinition $report, User $manager, Field $group, array $money): Collection
    {
        $query = $this->sums($report, $manager, $money, $group);
        $index = array_search($report->sort['field'] ?? null, array_column($money, 'code'), true);
        // With totals only, sorting by an amount puts the largest or smallest group first.
        if ($report->totalsOnly && $index !== false) $query->orderBy("s$index", $report->sort['dir']);

        return $query->orderBy('g', $this->groupDirection($report))->get();
    }

    private function groupDirection(ReportDefinition $report): string
    {
        return ($report->sort['field'] ?? null) === $report->group ? $report->sort['dir'] : 'asc';
    }

    /** Counts the matching rows (n) and adds up each amount (s0, s1, ...), for each group (g) and split (p) when given. */
    private function sums(ReportDefinition $report, User $manager, array $money, ?Field $group = null, ?Field $split = null): Builder
    {
        $records = $this->records($report, $manager)->selectRaw($report->topic->orderKey().' as id');
        $totals = DB::query()->selectRaw('COUNT(*) as n');
        foreach (array_values($money) as $index => $field) {
            $records->selectRaw("{$field->sql} as a$index");
            $totals->selectRaw("COALESCE(SUM(a$index), 0) as s$index");
        }
        foreach (['g' => $group, 'p' => $split] as $name => $field) {
            if (!$field) continue;
            $records->selectRaw($field->groupSql()." as $name");
            $totals->addSelect($name)->groupBy($name);
        }

        return $totals->fromSub($records, 'rp_rows');
    }

    private function sumRow(string $kind, string $label, array $columns, object $sums, array $money): array
    {
        $cells = $this->moneyCells($columns, $sums, $money);
        // The word goes in the first column, unless that column holds an amount.
        if (!$columns[0]->isMoney()) $cells[0] = $label;

        return ['kind' => $kind, 'label' => $label, 'cells' => $cells];
    }

    private function moneyCells(array $columns, object $sums, array $money): array
    {
        $codes = array_column($money, 'code');

        return array_map(function (Field $field) use ($sums, $codes) {
            $index = array_search($field->code, $codes, true);

            return $index === false ? '' : self::amount($sums->{"s$index"});
        }, $columns);
    }

    /* ---------------------------------------------------------------- charts */

    private function charts(ReportDefinition $report, User $manager): array
    {
        return array_map(fn (array $chart) => $this->chart($report, $manager, $chart), $report->charts);
    }

    private function chart(ReportDefinition $report, User $manager, array $chart): array
    {
        $by = $report->field($chart['by']);
        $split = $chart['split'] ? $report->field($chart['split']) : null;
        $counts = $chart['show'] === [ReportDefinition::COUNT];
        $shown = $counts ? [] : array_map(fn (string $code) => $report->field($code), $chart['show']);

        $rows = $this->sums($report, $manager, $shown, $by, $split)->limit(self::CHART_ROWS + 1)->get();

        $caption = $this->caption($report, $by, $split, $shown);
        $base = ['title' => $chart['title'] ?: $caption, 'caption' => $chart['title'] ? $caption : '', 'kind' => $chart['kind'], 'money' => !$counts, 'categories' => [], 'series' => []];
        if ($rows->count() > self::CHART_ROWS) return $base + ['message' => 'There is too much to draw. Choose a shorter date or another "For each".'];
        if ($rows->isEmpty()) return $base + ['message' => 'No records match these filters, so there is nothing to draw.'];

        $value = fn (object $row, int $index = 0) => $counts ? (int) $row->n : (int) $row->{"s$index"};
        [$categories, $keyOf] = $by->isDate() ? $this->months($rows) : $this->largest($rows, $value,
            ReportDefinition::CHARTS[$chart['kind']] === 'one' || in_array($chart['kind'], ['radar', 'sunburst'], true) ? self::SHARES : self::CATEGORIES);

        $series = [];
        $add = function (string $name, string $category, int $amount) use (&$series, $categories) {
            $series[$name] ??= array_fill_keys(array_keys($categories), 0);
            $series[$name][$category] += $amount;
        };
        if ($split) {
            [$parts, $partOf] = $this->splits($rows, $split, $manager, $report->topic);
            foreach ($rows as $row) $add($partOf($row->p), $keyOf($row->g), $value($row));
            $used = array_filter($parts, fn ($part) => isset($series[$part['name']]));
        } else {
            $used = $counts ? [['name' => 'Number of '.$report->topic->rowsName(), 'colour' => 0]]
                : array_map(fn (Field $field) => ['name' => $field->shortLabel(), 'colour' => $this->moneyColour($report, $manager, $field)], $shown);
            foreach ($rows as $row) foreach (array_values($used) as $index => $part) $add($part['name'], $keyOf($row->g), $value($row, $index));
        }

        return ['categories' => array_values($categories), 'other' => isset($categories["\0other"]),
            'series' => array_values(array_map(fn (array $part) => $part + [
                'data' => array_values(array_map(fn (int $amount) => $counts ? $amount : $amount / 100, $series[$part['name']])),
            ], $used)), 'time' => $by->isDate()] + $base;
    }

    /** An amount keeps its colour in every chart of the topic. */
    private function moneyColour(ReportDefinition $report, User $manager, Field $field): int
    {
        $money = array_filter($report->topic->fields($manager), fn (Field $any) => $any->isMoney());

        return (int) array_search($field->code, array_column($money, 'code'), true);
    }

    /** Every month from the first to the last, also the empty ones. Years when there are too many months. */
    private function months(Collection $rows): array
    {
        $months = $rows->pluck('g')->unique()->filter()->sort()->values();
        $none = $rows->contains(fn ($row) => $row->g === '' || $row->g === null) ? ["\0none" => 'No date'] : [];
        if ($months->isEmpty()) return [$none, fn () => "\0none"];

        $first = \Carbon\CarbonImmutable::parse($months->first().'-01');
        $last = \Carbon\CarbonImmutable::parse($months->last().'-01');
        $length = (int) $first->diffInMonths($last) + 1;
        $categories = [];
        if ($length > self::MONTHS) {
            for ($year = $first->year; $year <= $last->year; $year++) $categories["y$year"] = (string) $year;

            return [$categories + $none, fn ($month) => $month ? 'y'.substr($month, 0, 4) : "\0none"];
        }
        for ($index = 0; $index < $length; $index++) {
            $month = $first->addMonths($index);
            $categories[$month->format('Y-m')] = $month->format('m/Y');
        }

        return [$categories + $none, fn ($month) => $month ?: "\0none"];
    }

    /** The largest categories first; the rest are added together as "Other". */
    private function largest(Collection $rows, \Closure $value, int $limit): array
    {
        $totals = [];
        foreach ($rows as $row) {
            $key = 'k'.mb_strtolower((string) $row->g);
            $totals[$key] = [($totals[$key][0] ?? 0) + $value($row), $totals[$key][1] ?? (($row->g ?? '') === '' ? 'None' : (string) $row->g)];
        }
        uasort($totals, fn ($a, $b) => $b[0] <=> $a[0] ?: strcmp($a[1], $b[1]));
        $kept = count($totals) > $limit ? array_slice($totals, 0, $limit) : $totals;
        $categories = array_map(fn ($total) => $total[1], $kept);
        if (count($kept) < count($totals)) $categories["\0other"] = 'Other';

        return [$categories, function ($name) use ($kept) {
            $key = 'k'.mb_strtolower((string) $name);

            return isset($kept[$key]) ? $key : "\0other";
        }];
    }

    /** Parts of a split keep their colour whatever the filters are: it follows their place in the full list. */
    private function splits(Collection $rows, Field $split, User $manager, Topics\Topic $topic): array
    {
        $order = $split->type === Field::CHOICE ? array_flip(array_map(mb_strtolower(...), $this->choices->of($split, $manager, $topic))) : [];
        $names = $rows->pluck('p')->map(fn ($name) => (string) $name)->unique(fn ($name) => mb_strtolower($name))
            ->sortBy(fn ($name) => [$order[mb_strtolower($name)] ?? 9999, $name])->values();
        $parts = $byName = [];
        $free = count($order);
        foreach ($names as $index => $name) {
            $colour = $order[mb_strtolower($name)] ?? $free++;
            $kept = $index < ($names->count() > self::SPLITS ? self::SPLITS - 1 : self::SPLITS);
            $byName[mb_strtolower($name)] = $label = $kept ? ($name === '' ? 'None' : $name) : 'Other';
            $parts[$label] ??= ['name' => $label, 'colour' => $kept ? $colour : null];
        }

        // Two parts on screen never share a colour.
        $taken = [];
        foreach ($parts as &$part) {
            if ($part['colour'] === null) continue;
            for ($colour = $part['colour'] % self::SPLITS; isset($taken[$colour]) && count($taken) < self::SPLITS; $colour = ($colour + 1) % self::SPLITS);
            $taken[$part['colour'] = $colour] = true;
        }

        return [$parts, fn ($name) => $byName[mb_strtolower((string) $name)]];
    }

    private function caption(ReportDefinition $report, Field $by, ?Field $split, array $shown): string
    {
        $what = $shown ? implode(', ', array_map(fn (Field $field) => $field->shortLabel(), $shown)).' (RM)' : 'Number of '.$report->topic->rowsName();
        $each = $by->type === Field::DATE ? 'month ('.mb_strtolower($by->label).')' : mb_strtolower($by->label);

        return "$what for each $each".($split ? ", split by ".mb_strtolower($split->label) : '');
    }

    /* --------------------------------------------------------------- records */

    /** The company's records that match the date and filters. The company limit is always part of it. */
    private function records(ReportDefinition $report, User $manager): Builder
    {
        $query = $report->topic->query($manager);

        if ($report->date) {
            $field = $report->field($report->date['field']);
            [$from, $to] = DatePeriod::range($report->date['period'], $report->date['from'], $report->date['to']);
            if ($from) $query->whereRaw("{$field->sql} >= ?", [$from]);
            // The day after, so a time on the last day still counts.
            if ($to) $query->whereRaw("{$field->sql} < ?", [\Carbon\CarbonImmutable::parse($to)->addDay()->toDateString()]);
        }

        $asked = [];
        foreach ($report->filters as $filter) {
            $field = $report->field($filter['field']);
            if ($filter['op'] === 'is' && $field->type === Field::CHOICE) {
                $asked[$field->code][] = $filter['value'];
                continue;
            }
            match ($filter['op']) {
                'has' => $query->whereRaw("LOWER({$field->sql}) LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($filter['value'])).'%']),
                'is' => $query->whereRaw("LOWER({$field->sql}) = ?", [mb_strtolower($filter['value'])]),
                'not' => $query->whereRaw("LOWER(COALESCE({$field->sql}, '')) <> ?", [mb_strtolower($filter['value'])]),
                'gt', 'lt' => $query->whereRaw("{$field->sql} ".($filter['op'] === 'gt' ? '>' : '<').' '.self::number($field, $filter['value'])),
            };
        }
        // "Status is Paid" and "Status is Partial" together mean either one.
        foreach ($asked as $code => $values) {
            $sql = $report->field($code)->sql;
            $query->whereRaw("LOWER($sql) IN (".implode(', ', array_fill(0, count($values), '?')).')', array_map(mb_strtolower(...), $values));
        }
        foreach ($report->topic->hiddenUnlessAsked() as $code => $labels) {
            $sql = $report->topic->fields($manager)[$code]->sql;
            foreach (array_diff($labels, $asked[$code] ?? []) as $label) $query->whereRaw("$sql <> ?", [$label]);
        }

        return $query;
    }

    /** A checked number written into the SQL as a number: a text binding would compare as text in SQLite. */
    private static function number(Field $field, string $value): string
    {
        return $field->isMoney() ? (string) (int) round((float) $value * 100) : sprintf('%.2F', (float) $value);
    }

    /* ------------------------------------------------------------ formatting */

    private function format(Field $field, mixed $value): string
    {
        if ($value === null || $value === '') return '-';

        return match ($field->type) {
            Field::MONEY => self::amount($value),
            Field::NUMBER => rtrim(rtrim(number_format((float) $value, 2), '0'), '.'),
            Field::DATE => \Carbon\CarbonImmutable::parse($value)->format('d/m/Y'),
            Field::MONTH => \Carbon\CarbonImmutable::parse($value)->format('m/Y'),
            default => (string) $value,
        };
    }

    private function groupLabel(Field $group, mixed $value): string
    {
        if ($value === null || $value === '') return 'No '.mb_strtolower($group->label);

        return $group->isDate() ? substr($value, 5, 2).'/'.substr($value, 0, 4) : (string) $value;
    }

    private static function amount(mixed $cents): string
    {
        return number_format((int) $cents / 100, 2);
    }

    /* ------------------------------------------------------------ time limit */

    /** Stops a query that takes too long, so one report never slows the system down for everyone. */
    private function guarded(\Closure $run): array
    {
        $connection = DB::connection();
        $setting = match (true) {
            $connection instanceof MariaDbConnection, $connection instanceof MySqlConnection && $connection->isMaria() => ['max_statement_time', 1],
            $connection instanceof MySqlConnection => ['max_execution_time', 1000],
            default => null,
        };
        if (!$setting) return $run();

        [$name, $unit] = $setting;
        $connection->statement("SET SESSION $name = ".(int) config('reports.seconds') * $unit);
        try {
            return $run();
        } catch (QueryException $e) {
            if (!in_array((int) ($e->errorInfo[1] ?? 0), [1969, 3024], true)) throw $e;
            throw ValidationException::withMessages(['report' => 'This report takes too long. Choose a shorter date or add a filter.']);
        } finally {
            $connection->statement("SET SESSION $name = DEFAULT");
        }
    }
}
