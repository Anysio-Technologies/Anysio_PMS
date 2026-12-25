<?php

namespace App\Services\Reports;

use App\Models\Report;

/** The reports every company starts with. They are ordinary reports: a company may change or delete its copies. */
class DefaultReports
{
    /** Adds the ones this account never had. A default report it deleted does not come back. */
    public function giveTo(string $userId): void
    {
        $had = Report::withTrashed()->where('user_id', $userId)->whereNotNull('default_key')->pluck('default_key')->all();

        foreach (array_diff_key(self::all(), array_flip($had)) as $key => [$name, $about, $topic, $definition]) {
            Report::create([
                'user_id' => $userId, 'default_key' => $key, 'name' => $name, 'about' => $about,
                'topic' => $topic, 'definition' => $definition, 'is_shared' => true,
            ]);
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: array}> */
    public static function all(): array
    {
        $date = fn (string $field, string $period) => ['field' => $field, 'period' => $period, 'from' => null, 'to' => null];
        $filter = fn (string $field, string $op, string $value) => compact('field', 'op', 'value');
        $sort = fn (string $field, string $dir = 'asc') => compact('field', 'dir');
        $chart = fn (string $title, string $kind, string $by, array $show, ?string $split = null) => compact('title', 'kind', 'by', 'split', 'show');
        $report = fn (array $columns, ?array $date, array $filters, ?string $group, array $sort, array $charts) => [
            'columns' => $columns, 'date' => $date, 'filters' => $filters, 'group' => $group, 'totals_only' => false, 'sort' => $sort, 'charts' => $charts,
        ];

        return [
            'monthly_rental' => ['Monthly Rental Report', 'Rent billed, paid and still owed, by property', 'invoices', $report(
                ['unit', 'tenant', 'number', 'due', 'amount', 'paid', 'balance'], $date('month', 'this'), [$filter('type', 'is', 'Rent')], 'property', $sort('unit'),
                [$chart('Billed, paid and owed by property', 'column', 'property', ['amount', 'paid', 'balance']), $chart('Rent by status', 'donut', 'status', ['amount'])])],
            'payments_received' => ['Payments Received', 'Money received, by payment method', 'payments', $report(
                ['date', 'receipt', 'tenant', 'unit', 'type', 'amount'], $date('date', 'this'), [], 'method', $sort('date'),
                [$chart('How tenants pay', 'donut', 'method', ['amount']), $chart('Received by property', 'bar', 'property', ['amount'])])],
            'outstanding_balances' => ['Outstanding Balances', 'Who still owes, how much and for how many days', 'invoices', $report(
                ['tenant', 'phone', 'unit', 'number', 'type', 'due', 'late', 'balance'], null, [$filter('balance', 'gt', '0')], null, $sort('late', 'desc'),
                [$chart('Who owes the most', 'bar', 'tenant', ['balance']), $chart('Owed by property', 'donut', 'property', ['balance'])])],
            'leases_ending' => ['Leases Ending Soon', 'Leases to renew in the next 3 months', 'leases', $report(
                ['tenant', 'phone', 'property', 'unit', 'end', 'left', 'rent'], $date('end', 'next3'), [$filter('status', 'is', 'Current')], null, $sort('end'),
                [$chart('Leases ending each month', 'column', 'end', [ReportDefinition::COUNT]), $chart('Rent that may stop, by property', 'bar', 'property', ['rent'])])],
            'vacant_units' => ['Vacant Units', 'Empty units and their latest rent', 'units', $report(
                ['unit', 'owner', 'sqft', 'rent'], null, [$filter('status', 'is', 'Vacant')], 'property', $sort('unit'),
                [$chart('Latest rent of empty units', 'bar', 'unit', ['rent']), $chart('Empty units by property', 'donut', 'property', [ReportDefinition::COUNT])])],
            'maintenance_cost' => ['Maintenance Cost', 'Repair jobs and their cost, by property', 'maintenance', $report(
                ['date', 'job', 'title', 'unit', 'by', 'status', 'cost'], $date('date', 'year'), [], 'property', $sort('date'),
                [$chart('Cost each month', 'stackcol', 'date', ['cost'], 'by'), $chart('Cost by property', 'pie', 'property', ['cost'])])],
        ];
    }
}
