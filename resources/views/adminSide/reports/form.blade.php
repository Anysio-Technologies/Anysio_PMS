@php
    $isNew = !$report->exists;
    $back = $isNew ? route('admin.reports.index', $accountQuery) : route('admin.reports.show', $report);
    $options = [
        'topics' => $topics, 'topicCode' => $topicCode, 'definition' => $definition, 'isNew' => $isNew,
        'report' => ['name' => $report->name, 'shared' => (bool) $report->is_shared],
        'urls' => ['preview' => route('admin.reports.preview'), 'choices' => route('admin.reports.choices'), 'save' => $isNew ? route('admin.reports.store') : route('admin.reports.update', $report)],
        'csrf' => csrf_token(), 'account' => (object) $accountQuery, 'maxCharts' => config('reports.max_charts'),
    ];
    $periodOptions = collect($periods)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->prepend(['value' => 'none', 'label' => 'All dates']);
    $remove = 'flex h-[38px] w-9 shrink-0 items-center justify-center rounded-md text-xl leading-none text-gray-400 hover:bg-red-50 hover:text-red-600';
    $handle = 'flex h-10 w-10 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-gray-400 hover:text-indigo-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600';
    $grip = '<svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><circle cx="7" cy="5" r="1.5"/><circle cx="13" cy="5" r="1.5"/><circle cx="7" cy="10" r="1.5"/><circle cx="13" cy="10" r="1.5"/><circle cx="7" cy="15" r="1.5"/><circle cx="13" cy="15" r="1.5"/></svg>';
    $link = 'text-sm font-medium text-indigo-600 hover:text-indigo-900';
@endphp

<x-app-layout>
    <div class="min-h-screen bg-gray-50 py-12 font-sans" x-data="reportForm({{ Js::from($options) }})">
        <x-form.form action="" :async="true" :autofocus="false" @submit.prevent="save()" @keydown.enter.capture="if ($event.target.tagName === 'INPUT') $event.preventDefault()" class="mx-auto max-w-page px-4 sm:px-6 lg:px-8" novalidate>
            <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <a href="{{ $back }}" class="{{ $link }}">&lsaquo; {{ $isNew ? 'Back to reports' : 'Back to report' }}</a>
                    <h1 class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $isNew ? 'Create Report' : 'Edit Report' }}</h1>
                    <p class="mt-2 text-sm text-gray-500">Change the left side. The preview follows.</p>
                </div>
                <div class="flex gap-2">
                    <x-form.secondary-button :href="$back">Cancel</x-form.secondary-button>
                    <x-form.primary-button loading="saving">Save</x-form.primary-button>
                </div>
            </div>

            @if($hiddenColumns)
                <div class="rounded-lg border border-indigo-100 bg-indigo-50 px-4 py-3 text-sm text-indigo-700">This report has {{ $hiddenColumns }} more {{ Str::plural('column', $hiddenColumns) }} that your role is not allowed to see. Saving keeps {{ $hiddenColumns === 1 ? 'it' : 'them' }} for the people who are.</div>
            @endif

            <div class="grid items-start gap-6 lg:grid-cols-[minmax(22rem,26rem)_minmax(0,1fr)]">
                <div class="space-y-6 rounded-xl border border-gray-100 bg-white p-5 shadow-lg">
                    <div>
                        <x-form.input-label for="report-name" value="Report name" :required="true" class="mb-1" />
                        <x-form.text-input id="report-name" x-model="name" maxlength="80" placeholder="For example: Rent by owner" autocomplete="off" />
                    </div>

                    <div>
                        <x-form.input-label value="Data to show" class="mb-1" />
                        @if($isNew)
                            <x-reports.select choices="topicOptions" selected="topicCode" pick="chooseTopic(value)" label="Data to show" />
                        @else
                            <p class="text-sm text-gray-700" x-text="topic.name"></p>
                        @endif
                        <p class="mt-1 text-xs text-gray-500" x-text="topic.rowLabel + '.'"></p>
                    </div>

                    <fieldset class="space-y-3">
                        <legend class="mb-2 text-sm font-medium uppercase text-gray-700">Date and filters</legend>
                        <div x-show="dateFields.length" class="grid grid-cols-2 gap-2">
                            <x-reports.select x-show="dateFields.length > 1" choices="dateFields" selected="chosen.dateField" pick="chosen.dateField = value" label="Date to use" />
                            <p x-show="dateFields.length === 1" class="self-center text-sm text-gray-700" x-text="dateFields[0]?.label"></p>
                            <x-reports.select :choices="Js::from($periodOptions)" selected="chosen.period" pick="chosen.period = value" label="Period" />
                            <div x-show="chosen.period === 'between'" x-cloak class="col-span-2 grid grid-cols-2 gap-2">
                                <x-form.date-input id="report-from" name="report_from" x-model="chosen.from" aria-label="From" />
                                <x-form.date-input id="report-to" name="report_to" x-model="chosen.to" aria-label="To" />
                            </div>
                        </div>
                        <template x-for="filter in chosen.filters" :key="filter.id">
                            <div class="space-y-2 rounded-lg border border-gray-200 bg-gray-50 p-3">
                                <div class="flex gap-2">
                                    <x-reports.select class="min-w-0 flex-1" choices="filterFields" selected="filter.field" pick="chooseFilterField(filter, value)" label="Filter by" />
                                    <button type="button" class="{{ $remove }}" @click="removeFilter(filter)" aria-label="Remove filter">&times;</button>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <x-reports.select choices="rulesOf(filter)" selected="filter.op" pick="filter.op = value" label="Rule" />
                                    <div>
                                        <template x-if="field(filter.field).type === 'choice'">
                                            <x-reports.select choices="valuesOf(filter)" selected="filter.value" pick="filter.value = value" label="Value" />
                                        </template>
                                        <template x-if="field(filter.field).type !== 'choice'">
                                            <x-form.text-input x-model="filter.value" maxlength="150" aria-label="Value" x-bind:inputmode="field(filter.field).type === 'text' ? 'text' : 'decimal'" />
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <button type="button" class="{{ $link }}" x-show="chosen.filters.length < {{ (int) config('reports.max_filters') }}" @click="addFilter()">+ Add filter</button>
                        <div class="grid grid-cols-2 items-center gap-2 pt-1">
                            <div>
                                <x-form.input-label value="Group by" class="mb-1" />
                                <x-reports.select choices="groupOptions" selected="chosen.group" pick="chosen.group = value" label="Group by" />
                            </div>
                            <label x-show="chosen.group" class="mt-6 flex cursor-pointer items-center gap-2 text-sm text-gray-700"><x-form.checkbox x-model="chosen.totalsOnly" /> Show totals only</label>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend class="mb-2 text-sm font-medium uppercase text-gray-700">Columns</legend>
                        <div class="grid grid-cols-2 gap-x-4 gap-y-4">
                            <template x-for="section in sections" :key="section.name">
                                <div>
                                    <p class="mb-1 text-xs font-semibold uppercase tracking-wider text-gray-500" x-text="section.name"></p>
                                    <template x-for="field in section.fields" :key="field.code">
                                        <label class="flex min-h-[34px] cursor-pointer items-center gap-2 text-sm text-gray-700">
                                            <x-form.checkbox x-bind:checked="chosen.columns.includes(field.code)" @change="toggleColumn(field.code)" /> <span x-text="field.label"></span>
                                        </label>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </fieldset>

                    <section class="rounded-lg border border-gray-200 bg-gray-50 p-3">
                        <h2 class="text-sm font-medium uppercase text-gray-700">Column order</h2>
                        <p class="mb-2 text-xs text-gray-500" x-text="chosen.columns.length ? 'Drag a column up or down.' : 'Tick a column to add it.'"></p>
                        <ol x-show="chosen.columns.length" class="divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white" :class="dragging && 'select-none'">
                            <template x-for="(code, index) in chosen.columns" :key="code">
                                <li :data-key="code" class="flex items-center pr-3" :class="dragging === code && 'bg-indigo-50 ring-1 ring-inset ring-indigo-300'">
                                    <button type="button" class="{{ $handle }}" :class="dragging === code && '!cursor-grabbing text-indigo-600'" title="Drag to move" @pointerdown="drag($event, 'columns', code)"
                                        @keydown.arrow-up.prevent="step($event, 'columns', code, -1)" @keydown.arrow-down.prevent="step($event, 'columns', code, 1)"
                                        :aria-label="`Move ${field(code).label}, position ${index + 1} of ${chosen.columns.length}. Use the up and down arrow keys.`">{!! $grip !!}</button>
                                    <span class="w-6 text-xs tabular-nums text-gray-400" x-text="index + 1"></span>
                                    <span class="text-sm text-gray-700" x-text="field(code).label"></span>
                                </li>
                            </template>
                        </ol>
                    </section>

                    <section class="rounded-lg border border-gray-200 bg-gray-50 p-3">
                        <h2 class="text-sm font-medium uppercase text-gray-700">Charts</h2>
                        <p class="mb-2 text-xs text-gray-500">Add one chart for each thing you want to see, up to {{ config('reports.max_charts') }}. Click a chart to change it, or drag it up or down.</p>
                        <p x-show="!chosen.charts.length" class="text-sm text-gray-500">No charts. The list uses the full width.</p>
                        <ol x-show="chosen.charts.length" class="divide-y divide-gray-100 rounded-lg border border-gray-200 bg-white" :class="dragging && 'select-none'">
                            <template x-for="(chart, index) in chosen.charts" :key="chart.id">
                                <li :data-key="chart.id" :class="dragging === chart.id && 'bg-indigo-50 ring-1 ring-inset ring-indigo-300'">
                                    <div class="flex items-center">
                                        <button type="button" class="{{ $handle }}" title="Drag to move" @pointerdown="drag($event, 'charts', chart.id)"
                                            @keydown.arrow-up.prevent="step($event, 'charts', chart.id, -1)" @keydown.arrow-down.prevent="step($event, 'charts', chart.id, 1)"
                                            :aria-label="`Move ${chartName(chart)}, position ${index + 1} of ${chosen.charts.length}. Use the up and down arrow keys.`">{!! $grip !!}</button>
                                        <button type="button" class="min-w-0 flex-1 truncate py-2 text-left text-sm font-medium" :class="openChart === chart.id ? 'text-indigo-700' : 'text-gray-700 hover:text-indigo-600'"
                                            :aria-expanded="openChart === chart.id" @click="openChart = openChart === chart.id ? '' : chart.id" x-text="chartName(chart)"></button>
                                        <button type="button" class="{{ $remove }}" @click="removeChart(chart)" :aria-label="`Remove ${chartName(chart)}`">&times;</button>
                                    </div>
                                    <template x-if="openChart === chart.id && !dragging">
                                        <div class="space-y-3 border-t border-gray-100 p-3">
                                            <div>
                                                <x-form.input-label value="Chart title (optional)" class="mb-1" />
                                                <x-form.text-input x-model="chart.title" maxlength="60" placeholder="For example: Who owes the most" aria-label="Chart title" />
                                            </div>
                                            <div x-data="{ gallery: false }" @click.outside="gallery = false" @keydown.escape="gallery = false">
                                                <x-form.input-label value="Kind of chart" class="mb-1" />
                                                <button type="button" @click="gallery = !gallery" :aria-expanded="gallery" class="flex h-[38px] w-full items-center gap-2 rounded-md border border-gray-300 bg-white px-3 text-sm text-gray-900 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                                                    <svg class="h-5 w-5 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="kindOf(chart).icon" /></svg>
                                                    <span x-text="kindOf(chart).name"></span>
                                                    <svg class="ml-auto h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                                </button>
                                                <div x-show="gallery" x-cloak class="mt-1 space-y-3 rounded-md border border-gray-200 bg-white p-3 shadow-xl">
                                                    <template x-for="group in kindGroups" :key="group.name">
                                                        <div>
                                                            <p class="mb-1 text-xs font-semibold uppercase tracking-wider text-gray-500" x-text="group.name"></p>
                                                            <div class="grid grid-cols-2 gap-1">
                                                                <template x-for="kind in group.kinds" :key="kind.code">
                                                                    <button type="button" @click="changeChart(chart, { kind: kind.code }); gallery = false" :aria-pressed="chart.kind === kind.code"
                                                                        class="flex min-h-[38px] items-center gap-2 rounded-md px-2 text-left text-sm" :class="chart.kind === kind.code ? 'bg-indigo-50 font-medium text-indigo-700' : 'text-gray-700 hover:bg-gray-50'">
                                                                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="kind.icon" /></svg>
                                                                        <span x-text="kind.name"></span>
                                                                    </button>
                                                                </template>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <x-form.input-label value="For each" class="mb-1" />
                                                    <x-reports.select choices="chartOptions.by.map(([value, label]) => ({ value, label }))" selected="chart.by" pick="changeChart(chart, { by: value })" label="For each" />
                                                </div>
                                                <div x-show="!['one', 'two'].includes(kindOf(chart).needs)">
                                                    <x-form.input-label value="Split by" class="mb-1" />
                                                    <x-reports.select choices="[...(kindOf(chart).needs === 'split' ? [] : [{ value: 'none', label: 'No split' }]), ...chartOptions.split.filter(([code]) => code !== chart.by).map(([value, label]) => ({ value, label }))]"
                                                        selected="chart.split" pick="changeChart(chart, { split: value })" label="Split by" />
                                                </div>
                                            </div>
                                            <div role="group" aria-label="Show">
                                                <p class="mb-1 text-sm font-medium uppercase text-gray-700">Show</p>
                                                <template x-for="[code, label] in chartOptions.show" :key="code">
                                                    <label class="flex min-h-[34px] cursor-pointer items-center gap-2 text-sm text-gray-700">
                                                        <x-form.checkbox x-bind:checked="chart.show.includes(code)" @change="toggleMeasure(chart, code); $nextTick(() => $el.checked = chart.show.includes(code))" /> <span x-text="label"></span>
                                                    </label>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                </li>
                            </template>
                        </ol>
                        <button type="button" class="{{ $link }} mt-3" x-show="mayAddChart" @click="addChart()">+ Add chart</button>
                    </section>

                    @if($report->isDefault())
                        <p class="text-sm text-gray-500">Everyone in your company with report access can see this default report.</p>
                    @elseif($mayShare)
                        <fieldset>
                            <legend class="mb-1 text-sm font-medium uppercase text-gray-700">Who can see it</legend>
                            @foreach([0 => 'Only me', 1 => 'Everyone in my company with report access'] as $value => $text)
                                <label class="flex min-h-[34px] cursor-pointer items-center gap-2 text-sm text-gray-700">
                                    <input type="radio" name="report_shared" @checked((int) $report->is_shared === $value) @change="shared = {{ $value ? 'true' : 'false' }}" class="border-gray-300 text-indigo-600 focus:ring-indigo-500"> {{ $text }}
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                </div>

                <section class="min-w-0 overflow-hidden rounded-xl border border-gray-100 bg-white shadow-lg lg:sticky lg:top-4" aria-label="Preview">
                    <div class="border-b border-gray-100 p-5">
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Preview</p>
                        <h2 class="mt-1 break-words text-xl font-semibold text-slate-800" x-text="name.trim() || 'Untitled report'"></h2>
                        <p class="mt-1 text-sm text-gray-500" x-text="[summary || 'All records', topic.rowLabel].join(' · ')"></p>
                    </div>
                    <div class="overflow-y-auto lg:max-h-[calc(100vh-10rem)]"><x-reports.result :boxed="false"><span x-show="result.pages > 1">The first page is shown.</span></x-reports.result></div>
                </section>
            </div>
            </div>
        </x-form.form>
    </div>
</x-app-layout>
