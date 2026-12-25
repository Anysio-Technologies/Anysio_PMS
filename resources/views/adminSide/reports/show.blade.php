@php
    $options = [
        'dataUrl' => route('admin.reports.data', $report), 'documentUrl' => route('admin.reports.document', $report),
        'date' => $definition->date, 'title' => $report->name, 'hasCharts' => $definition->charts !== [],
    ];
    $dateField = $definition->dateField();
    $periodOptions = collect($periods)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->prepend(['value' => 'none', 'label' => 'All dates']);
@endphp

<x-app-layout>
    <div class="min-h-screen bg-gray-50 py-12 font-sans" x-data="reportView({{ Js::from($options) }})">
        <div class="mx-auto max-w-page space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <a href="{{ route('admin.reports.index', $accountQuery) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-900">&lsaquo; Back to reports</a>
                    <h1 class="mt-1 break-words text-3xl font-bold tracking-tight text-slate-900">{{ $report->name }}</h1>
                    <p class="mt-2 text-sm text-gray-500">{{ implode(' · ', [$definition->topic->rowLabel(), ...$definition->describeFilters()]) }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if($mayEdit)<x-form.secondary-button :href="route('admin.reports.edit', $report)">Edit</x-form.secondary-button>@endif
                    @if($mayPrint)<x-form.primary-button type="button" @click="openPrint()" x-bind:disabled="!result.rows.length">Print</x-form.primary-button>@endif
                </div>
            </div>

            @if($definition->hiddenColumns)
                <div class="rounded-lg border border-indigo-100 bg-indigo-50 px-4 py-3 text-sm text-indigo-700">
                    {{ $definition->hiddenColumns }} {{ Str::plural('column', $definition->hiddenColumns) }} in this report {{ $definition->hiddenColumns === 1 ? 'is' : 'are' }} hidden, because your role is not allowed to see {{ $definition->hiddenColumns === 1 ? 'it' : 'them' }}.
                </div>
            @endif

            @if($dateField)
                <div class="flex flex-wrap items-end gap-4 rounded-xl border border-gray-100 bg-white p-5 shadow-lg">
                    <div class="w-full sm:w-60">
                        <x-form.input-label :value="$dateField->label" class="mb-1" />
                        <x-reports.select :choices="Js::from($periodOptions)" selected="period" pick="choosePeriod(value)" :label="$dateField->label" />
                    </div>
                    <div x-show="period === 'between'" x-cloak class="flex flex-wrap items-end gap-4">
                        <div class="w-40"><x-form.input-label for="report-from" value="From" class="mb-1" /><x-form.date-input id="report-from" name="report_from" x-model="from" /></div>
                        <div class="w-40"><x-form.input-label for="report-to" value="To" class="mb-1" /><x-form.date-input id="report-to" name="report_to" x-model="to" /></div>
                    </div>
                </div>
            @endif

            <x-reports.result>
                <div x-show="result.pages > 1" class="flex items-center gap-2">
                    <x-form.secondary-button size="sm" @click="goTo(result.page - 1)" x-bind:disabled="result.page <= 1 || loading">Previous</x-form.secondary-button>
                    <span x-text="`Page ${result.page} of ${result.pages}`"></span>
                    <x-form.secondary-button size="sm" @click="goTo(result.page + 1)" x-bind:disabled="result.page >= result.pages || loading">Next</x-form.secondary-button>
                </div>
            </x-reports.result>
        </div>
    </div>
</x-app-layout>
