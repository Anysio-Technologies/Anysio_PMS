{{--
    Lease Activity: how many leases were New, Renewed, Ended and Checked Out in each month
    of the last 12 months (ending this month), or of the start-to-end years the user picks,
    with the busiest month of each. Data from App\Services\LeaseActivityService.
    ApexCharts is downloaded on demand by window.loadApexCharts() (resources/js/app.js).
--}}
@props(['activity'])
@php
    // Categorical slots 1-4 in fixed order (validated for colour-blind separation).
    $colors = ['New' => '#257de0', 'Renew' => '#f47230', 'End' => '#00b894', 'Check Out' => '#f2a600'];
    $period = $activity['from'].' – '.$activity['to'];
    $startYear = request('activity_start_year');
    $endYear = request('activity_end_year');
    $byYear = filled($startYear) || filled($endYear);
    $yearOptions = collect($activity['years'])->mapWithKeys(fn ($year) => [$year => (string) $year])->all();
    $otherFilters = request()->except(['activity_start_year', 'activity_end_year']);
    $resetUrl = request()->url().($otherFilters ? '?'.http_build_query($otherFilters) : '').'#activity-section';
    $hasActivity = array_sum($activity['totals']) > 0;
    $chart = [
        'categories' => $activity['months'],
        'series' => collect($activity['series'])->map(fn ($data, $name) => ['name' => $name, 'data' => $data])->values(),
        'colors' => array_values($colors),
    ];
@endphp
<div id="activity-section" {{ $attributes->merge(['class' => 'bg-white rounded-2xl shadow-sm border border-slate-100 p-6 flex flex-col min-w-0']) }}>
    <div class="flex justify-between items-start gap-4 mb-3">
        <div>
            <h3 class="font-bold text-slate-900 text-base uppercase tracking-wider">Lease Activity</h3>
            <p class="text-sm text-slate-500">{{ $byYear ? 'By year' : 'Last 12 months' }}</p>
        </div>
        <span class="text-sm bg-slate-100 text-slate-600 px-2.5 py-1 rounded-full font-semibold whitespace-nowrap">{{ $period }}</span>
    </div>

    {{-- Start / End Year: January of the start year to December of the end year (up to 5 years). --}}
    <x-form.form method="GET" :autofocus="false" :action="request()->url().'#activity-section'" class="flex flex-wrap items-center gap-2 mb-4">
        @foreach($otherFilters as $name => $value)
            @foreach(is_array($value) ? $value : [$value] as $entry)
                @if(is_scalar($entry))<input type="hidden" name="{{ $name }}{{ is_array($value) ? '[]' : '' }}" value="{{ $entry }}">@endif
            @endforeach
        @endforeach
        <div class="w-32">
            <x-form.input-select id="activity_start_year" name="activity_start_year" :openOnFocus="false" :options="$yearOptions"
                :value="(string) $startYear" placeholder="Start Year" aria-label="Start Year"
                x-on:change="$el.closest('form').submit()" />
        </div>
        <span class="text-sm text-slate-400">to</span>
        <div class="w-32">
            <x-form.input-select id="activity_end_year" name="activity_end_year" :openOnFocus="false" :options="$yearOptions"
                :value="(string) $endYear" placeholder="End Year" aria-label="End Year"
                x-on:change="$el.closest('form').submit()" />
        </div>
        @if($byYear)
            <a href="{{ $resetUrl }}" class="text-sm font-semibold text-indigo-600 hover:text-indigo-900 hover:underline">Last 12 months</a>
        @endif
    </x-form.form>

    @if(! $hasActivity)
        <x-dashboard.empty-row>No lease activity found for {{ $period }}.</x-dashboard.empty-row>
    @else
        <div x-data="{ failed: false }"
             x-init="window.renderLeaseActivityChart($refs.chart, {{ \Illuminate\Support\Js::from($chart) }}).catch(() => failed = true)">
            <div x-ref="chart" style="min-height: 280px" role="img"
                 aria-label="Line chart of new, renewed, ended and checked-out leases for each month from {{ $period }}" x-show="!failed"></div>
            {{-- Not the error window: the chart draws by itself, so a pop-up would cover the dashboard on every visit. --}}
            <p x-cloak x-show="failed" role="alert" class="text-sm text-slate-500">The chart could not be loaded. Check your internet connection and refresh the page. The totals below are still correct.</p>
        </div>

        {{-- Totals and busiest month: the same numbers as the chart, readable without colour. --}}
        <div class="mt-4 overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="border-b border-slate-100 text-xs uppercase tracking-wider font-bold text-slate-400">
                        <th class="py-2 px-2">Type</th>
                        <th class="py-2 px-2">Total</th>
                        <th class="py-2 px-2">Busiest Month</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    @foreach($colors as $type => $color)
                        <tr>
                            <td class="py-2 px-2 font-semibold text-slate-700">
                                <span class="inline-flex items-center gap-2">
                                    <span class="h-3 w-3 shrink-0 rounded-sm" style="background-color: {{ $color }}" aria-hidden="true"></span>
                                    {{ $type }}
                                </span>
                            </td>
                            <td class="py-2 px-2 text-slate-700">{{ $activity['totals'][$type] }}</td>
                            <td class="py-2 px-2 text-slate-600">
                                @if($activity['busiest'][$type])
                                    {{ $activity['busiest'][$type] }} ({{ max($activity['series'][$type]) }})
                                @else
                                    <span class="text-slate-400">None</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

@once
    <script>
        // One line per lease type across the 12 months. Shared tooltip lists all four counts for the hovered month.
        window.leaseActivityChartOptions = (data) => ({
            chart: { type: 'line', height: 280, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', animations: { enabled: false } },
            series: data.series,
            colors: data.colors,
            stroke: { width: 2, curve: 'straight' },
            markers: { size: 4, strokeWidth: 2, strokeColors: '#ffffff', hover: { size: 6 } },
            dataLabels: { enabled: false },
            legend: { position: 'top', horizontalAlign: 'left', fontSize: '13px', labels: { colors: '#334155' }, markers: { size: 6, shape: 'square' } },
            xaxis: { categories: data.categories, axisBorder: { color: '#e2e8f0' }, axisTicks: { show: false }, labels: { style: { colors: '#64748b' } } },
            yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => Math.round(value), style: { colors: '#64748b' } } },
            grid: { borderColor: '#f1f5f9', strokeDashArray: 0, xaxis: { lines: { show: false } } },
            tooltip: { shared: true, intersect: false, y: { formatter: (value) => value + (value === 1 ? ' lease' : ' leases') } },
        });

        window.renderLeaseActivityChart = async (element, data) => {
            const ApexCharts = await window.loadApexCharts();
            await new ApexCharts(element, window.leaseActivityChartOptions(data)).render();
        };
    </script>
@endonce
