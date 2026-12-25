@props(['boxed' => true])
{{-- The list of a report with its charts. Reads `result`, `loading` and `error` of the Alpine page around it, and calls its sortBy(). --}}
@php
    $box = $boxed ? 'rounded-xl border border-gray-100 bg-white shadow-lg' : '';
    // Status colours of the Anysio theme, by the labels that reports use.
    $badges = [];
    foreach ([
        'border-emerald-200 bg-emerald-100 text-emerald-800' => ['Paid', 'Current', 'Occupied', 'Completed'],
        'border-amber-200 bg-amber-100 text-amber-800' => ['Unpaid', 'Pending', 'Vacant', 'Check Out'],
        'border-rose-200 bg-rose-100 text-rose-800' => ['Overdue', 'Maintenance'],
        'border-blue-200 bg-blue-100 text-blue-800' => ['Partial', 'In progress'],
    ] as $classes => $labels) {
        foreach ($labels as $label) $badges[$label] = $classes;
    }
@endphp
<div class="report-panes" :aria-busy="loading">
    <div :class="result.charts.length && 'has-charts'" class="transition-opacity" :style="loading && result.count_label && 'opacity: .55'">
        <section class="min-w-0 {{ $box }} {{ $boxed ? 'overflow-hidden' : '' }}" aria-label="List">
            <div x-show="error" x-cloak role="alert" class="m-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700" x-text="error"></div>
            <x-loading-skeleton variant="table-rows" label="Loading the report..." columns="5" x-show="loading && !result.count_label && !error" />
            <div x-show="result.count_label && !error" x-cloak>
                <p x-show="!result.rows.length" class="px-6 py-10 text-center text-sm text-gray-500"
                    x-text="result.count && !result.columns.length ? (result.hidden_columns ? 'Your role cannot see the columns in this report.' : 'Tick a column on the left and it appears here.') : 'Nothing matches this date and these filters.'"></p>
                <div x-show="result.rows.length" class="overflow-x-auto" x-ref="lines">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-gray-200 bg-gray-50">
                            <tr>
                                <template x-for="column in result.columns" :key="column.code">
                                    <th scope="col" class="whitespace-nowrap p-0 text-xs font-semibold uppercase tracking-wider text-gray-500" :data-column="column.code"
                                        :class="[column.right ? 'text-right' : 'text-left', typeof highlight !== 'undefined' && highlight === column.code ? 'bg-indigo-100' : '']"
                                        :aria-sort="result.sort?.field === column.code ? (result.sort.dir === 'desc' ? 'descending' : 'ascending') : 'none'">
                                        <button type="button" @click="sortBy(column.code)" title="Sort"
                                            class="inline-flex w-full items-center gap-1 px-3 py-3 font-semibold uppercase tracking-wider hover:text-indigo-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600" :class="column.right && 'justify-end'">
                                            <span x-text="column.label"></span>
                                            <span x-show="result.sort?.field === column.code" aria-hidden="true" class="text-indigo-600" x-text="result.sort?.dir === 'desc' ? '↓' : '↑'"></span>
                                        </button>
                                    </th>
                                </template>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, number) in result.rows" :key="result.stamp + '-' + number">
                                <tr :class="{ group: 'bg-indigo-50 font-semibold text-indigo-900', row: 'border-b border-gray-100 text-gray-700 hover:bg-indigo-50', subtotal: 'border-b border-gray-300 font-semibold text-slate-900', total: 'border-t-2 border-gray-300 bg-gray-50 font-bold text-slate-900' }[row.kind]">
                                    <template x-if="row.kind === 'group'">
                                        <td class="px-3 py-2.5" :colspan="result.columns.length" x-text="row.label"></td>
                                    </template>
                                    <template x-for="(text, index) in row.cells || []" :key="index">
                                        <td class="whitespace-nowrap px-3 py-2.5" :class="[result.columns[index]?.right && 'text-right tabular-nums', typeof highlight !== 'undefined' && highlight === result.columns[index]?.code && 'bg-indigo-50']">
                                            <span x-text="text" :class="row.kind === 'row' && result.columns[index]?.badge && text !== '-' && ['inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold uppercase', @js($badges)[text] || 'border-gray-200 bg-gray-100 text-gray-800']"></span>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-3 py-3 text-sm text-gray-500">
                    <span><span x-text="result.count_label"></span><span x-show="result.rows.length">. Click a heading to sort.</span></span>
                    {{ $slot }}
                </div>
            </div>
        </section>
        <template x-if="result.charts.length">
            <div class="grid min-w-0 gap-5">
                <template x-for="(chart, place) in result.charts" :key="place">
                    <section class="min-w-0 p-5 {{ $box }}" x-data="reportChart()" x-effect="show(chart)" :aria-label="chart.title">
                        <h2 class="text-sm font-semibold text-slate-900" x-text="chart.title"></h2>
                        <p x-show="chart.caption" class="mt-0.5 text-xs text-gray-500" x-text="chart.caption"></p>
                        <p x-show="message" class="py-10 text-center text-sm text-gray-500" x-text="message"></p>
                        <div x-show="!message" x-ref="canvas" class="mt-3 h-72 w-full" role="img" :aria-label="chart.title + '. The same figures are in the list.'"></div>
                    </section>
                </template>
            </div>
        </template>
    </div>
</div>
