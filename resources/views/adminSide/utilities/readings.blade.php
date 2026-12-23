<x-app-layout>

    @php

        $currentMonthLabel = \Carbon\Carbon::parse($month.'-01')->format('m/Y');

        $previousMonthLabel = \Carbon\Carbon::parse($month.'-01')->subMonthNoOverflow()->format('m/Y');

        $earlierMonthLabel = \Carbon\Carbon::parse($month.'-01')->subMonthsNoOverflow(2)->format('m/Y');

        $oldRows = json_decode(old('readings', 'null'), true);

        $oldSelection = json_decode(old('selected_services', '[]'), true);

        $readingConfig = ['rows' => $readingRows, 'hierarchy' => $readingHierarchy, 'readingDate' => old('reading_date', $readingDate), 'oldRows' => $oldRows, 'selectedIds' => is_array($oldSelection) ? array_values($oldSelection) : [], 'tariffPlan' => $tariffPlan ?? null, 'building' => old('building', request('building', '')), 'draftKey' => 'utility-readings:'.auth()->id().':'.$manager->id.':'.$month, 'draftScope' => auth()->id().':'.$manager->id.':'.$month, 'savedDraft' => session('utility_reading_draft_saved'), 'notices' => session('utility_reading_notices', []),
            'smartScan' => $smartScan + ['url' => route('admin.utilities.readings.scan'), 'removeUrl' => route('admin.utilities.readings.scans.remove'), 'csrf' => csrf_token(), 'managerId' => $manager->id, 'month' => $month,
                'saveUrl' => route('admin.utilities.readings.save'), 'orderUrl' => route('admin.utilities.readings.round-order'), 'scope' => auth()->id().':'.$manager->id.':'.$month]];

        $propertyOptions = ['' => 'All properties'] + collect($readingHierarchy)->where('level', 0)->mapWithKeys(fn ($node) => [str_replace('property-', '', $node['key']) => $node['label']])->all();

        $needsPreviousDate = collect($readingRows)->contains(fn ($row) => !$row['locked'] && !$row['previousDate']);

    @endphp

    {{-- Page data as a JSON block: much smaller than an escaped x-data attribute on sites with hundreds of meters. --}}
    <script type="application/json" id="utility-readings-config">{!! json_encode($readingConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
    <div class="py-5 sm:py-10 bg-gray-50 min-h-screen" x-data="utilityReadings(JSON.parse(document.getElementById('utility-readings-config').textContent))"

        @if($invoicePreview ?? null) x-init="openInvoicePreview()" @endif

        @input="persistDraft()" @change="persistDraft()"
        @pagehide.window="persistDraft()"
        @pageshow.window="if ($event.persisted) window.location.reload()"
        @beforeunload.window="if (hasChanges && !submitting && !persistDraft()) { $event.preventDefault(); $event.returnValue = ''; }">

        <div class="max-w-page mx-auto px-3 sm:px-6 lg:px-8 space-y-4">

            <div class="flex flex-wrap items-end justify-between gap-3">

                <div>
                    <a href="{{ route('admin.utilities.index', ['management_user_id' => $manager->id, 'type' => 'water']) }}" class="inline-flex items-center text-indigo-600 hover:text-indigo-900 text-sm font-medium transition-colors">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>Back to Utilities
                    </a>
                    <h1 class="mt-2 text-3xl font-bold text-slate-900">Water Reading Entry</h1>
                    <p class="mt-1 text-sm text-gray-500">{{ $manager->name }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @canany(['super-admin', 'utilities.tariff tab'])
                        <a href="{{ route('admin.settings.index', ['tab' => 'utility', 'management_user_id' => $manager->id]) }}" class="mr-2 text-sm font-medium text-indigo-600 hover:text-indigo-900 hover:underline">Water Tariffs</a>
                    @endcanany
                    @if($smartScan['enabled'] && $smartScan['available'])
                        <x-form.secondary-button type="button" @click="scanPanelOpen = !scanPanelOpen" x-bind:aria-expanded="scanPanelOpen">Upload Photos</x-form.secondary-button>
                        <x-form.primary-button type="button" @click="openWalk()"><span x-text="walkOrder.length ? 'Continue Walk Round' : 'Start Walk Round'">Start Walk Round</span></x-form.primary-button>
                    @endif
                </div>

            </div>

            {{-- Whoever saves a meter first is kept, so a reading typed after that is listed here with both numbers. --}}
            <section x-show="notices.length" x-cloak role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-bold">Readings not saved (<span x-text="notices.length"></span>)</h2>
                    <x-form.secondary-button type="button" @click="notices = []">Dismiss</x-form.secondary-button>
                </div>
                <ul class="mt-2 max-h-60 space-y-2 overflow-y-auto">
                    <template x-for="notice in notices" :key="notice.id">
                        <li><button type="button" class="font-semibold underline" @click="openCheck(rowsById[notice.id])" x-text="notice.label"></button>: <span x-text="noticeText(notice)"></span></li>
                    </template>
                </ul>
            </section>

            {{-- Property, billing month, reading date and progress in one bar. --}}
            <div class="grid gap-3 rounded-xl border border-gray-100 bg-white p-4 shadow-lg sm:grid-cols-2 lg:grid-cols-4 lg:items-end">

                <div class="min-w-0"><x-form.input-label value="Property" class="mb-2" /><x-form.input-select :options="$propertyOptions" :value="old('building', request('building', ''))" x-effect="selectedValues = [selectedProperty || '']" @change="if ($event.detail) selectProperty($event.detail.value || '')" /></div>

                <x-form.form method="GET" action="{{ route('admin.utilities.readings') }}" :autofocus="false" class="min-w-0">
                    <x-form.text-input type="hidden" name="building" x-bind:value="selectedProperty" />
                    <x-form.text-input type="hidden" name="management_user_id" :value="$manager->id" />
                    <x-form.input-label for="reading-month" value="Billing month" class="mb-2" :info="__('The billing cycle is separate from the actual reading date. A reading may be collected in a different month.')" />
                    <x-form.date-input id="reading-month" name="month" mode="month" :value="$month" :data-current-month="$month" required
                        @change="if ($el.form.elements.month.value && $el.form.elements.month.value !== $el.dataset.currentMonth && !loading) $el.form.requestSubmit()" />
                </x-form.form>

                <div class="min-w-0">
                    <x-form.input-label for="bulk-reading-date" value="Reading date" :required="true" class="mb-2" />
                    <x-form.date-input id="bulk-reading-date" name="reading_date" :disable-mobile="true" x-model="readingDate" :value="old('reading_date', $readingDate)" :max-date="today()->toDateString()" required />
                </div>

                {{-- Counts include readings not saved yet. --}}
                <div class="min-w-0 space-y-2 lg:pb-2">
                    <div class="flex items-center justify-between gap-3 text-sm text-gray-600">
                        <span><strong class="text-slate-900" x-text="(selectedProperty ? propertyProgress : progress).entered"></strong> of <strong x-text="(selectedProperty ? propertyProgress : progress).total"></strong> meters entered<span x-show="selectedProperty" x-cloak> in this property</span></span>
                        <span class="font-semibold text-indigo-700" x-text="(selectedProperty ? propertyProgress : progress).percent + '%'"></span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-gray-100" role="progressbar" x-bind:aria-valuenow="(selectedProperty ? propertyProgress : progress).percent" aria-valuemin="0" aria-valuemax="100" aria-label="Meter readings entered"><div class="h-full rounded-full bg-indigo-600 transition-all" x-bind:style="{ width: (selectedProperty ? propertyProgress : progress).percent + '%' }"></div></div>
                </div>

            </div>

            @canany(['super-admin', 'utilities.generate invoices'])
                <x-form.form id="water-invoice-preview-form" method="GET" action="{{ route('admin.utilities.readings') }}" :autofocus="false">
                    <x-form.text-input type="hidden" name="management_user_id" :value="$manager->id" />
                    <x-form.text-input type="hidden" name="month" :value="$month" />
                    <x-form.text-input type="hidden" name="building" x-bind:value="selectedProperty" />
                    <x-form.text-input type="hidden" name="preview_invoices" value="1" />
                </x-form.form>
            @endcanany

            @if($tariffUpdates ?? [])
                <x-form.form id="water-tariff-update-form" method="POST" action="{{ route('admin.utilities.readings.recalculate') }}" :autofocus="false">
                    <x-form.text-input type="hidden" name="management_user_id" :value="$manager->id" />
                    <x-form.text-input type="hidden" name="month" :value="$month" />
                    <x-form.text-input type="hidden" name="building" x-bind:value="selectedProperty" />
                    <x-form.text-input type="hidden" name="preview_invoices" :value="($invoicePreview ?? null) ? 1 : 0" />
                    <x-utilities.tariff-update-notice :updates="$tariffUpdates" />
                </x-form.form>
            @endif

            {{-- With the add-on, the photo drop box opens from Upload Photos (and stays open while photos are read). --}}
            @if($smartScan['enabled'] && $smartScan['available'])
                <div x-show="scanPanelOpen || scanTotal > 0 || scanUnmatched.length" x-cloak>
                    <x-utilities.smart-scan-panel :smart-scan="$smartScan" :rows="$readingRows" />
                </div>
                <x-utilities.meter-walk />
            @else
                <x-utilities.smart-scan-panel :smart-scan="$smartScan" :rows="$readingRows" />
            @endif
            {{-- Also for photos saved before the add-on was turned off. --}}
            <x-modals.receipt-preview-modal title="Meter Photo" imageAlt="Water meter photo" :shake-on-backdrop="true" />

            {{-- Status tabs, search and the manage switch. Above the save form: the search is a form, and a form inside another one ends the outer one, which leaves Save Readings doing nothing. --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2" role="group" aria-label="Show meters">
                    @foreach(['all' => 'All', 'todo' => 'To do', 'check' => 'Needs check', 'done' => 'Done'] as $tab => $tabLabel)
                        <button type="button" @click="setStatusFilter('{{ $tab }}')" x-bind:aria-pressed="statusFilter === '{{ $tab }}'"
                            class="inline-flex h-9 items-center gap-2 rounded-full border px-3.5 text-xs font-semibold uppercase tracking-wider transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            x-bind:class="statusFilter === '{{ $tab }}' ? 'border-indigo-600 bg-indigo-600 text-white' : '{{ $tab === 'check' ? 'border-rose-200 bg-white text-rose-700 hover:bg-rose-50' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}'">
                            {{ $tabLabel }}
                            <span class="rounded-full px-2 py-0.5 text-[11px]" x-bind:class="statusFilter === '{{ $tab }}' ? 'bg-white/25' : 'bg-gray-100'" x-text="statusCounts.{{ $tab }}"></span>
                        </button>
                    @endforeach
                </div>
                <div class="flex flex-1 flex-wrap items-center justify-end gap-2">
                    {{-- Filters units in the browser as you type; all meters stay loaded. --}}
                    <div class="min-w-0 basis-full sm:basis-auto sm:flex-1 sm:max-w-sm"><x-form.form method="GET" action="{{ route('admin.utilities.readings') }}" :async="true" :autofocus="false" @submit.prevent="setFilter($event.currentTarget.elements.search.value)" @input="if ($event.target.name === 'search') setFilter($event.target.value)">
                        <x-table.search :async="true" :compact="true" placeholder="Search unit, room or meter no..." />
                    </x-form.form></div>
                    @canany(['super-admin', 'utilities.manage meters', 'utilities.reading history', 'utilities.generate invoices'])
                        <x-form.secondary-button @click="manageMeters = !manageMeters" x-bind:aria-expanded="manageMeters"><span x-text="manageMeters ? 'Finish managing' : 'Manage meters'"></span></x-form.secondary-button>
                    @endcanany
                </div>
            </div>

            <x-form.form id="water-readings-form" method="POST" action="{{ route('admin.utilities.readings.save') }}" :autofocus="false" @submit.capture="submitting = true" class="space-y-4">

                <x-form.text-input type="hidden" name="management_user_id" :value="$manager->id" />
                <x-form.text-input type="hidden" name="month" :value="$month" />
                <x-form.text-input type="hidden" name="building" x-bind:value="selectedProperty" />
                <x-form.text-input type="hidden" name="readings" x-bind:value="payload" />
                <x-form.text-input type="hidden" name="reading_date" :value="old('reading_date', $readingDate)" x-bind:value="readingDate" />

                @if($needsPreviousDate)
                    <details class="rounded-xl border border-gray-200 bg-white p-4">
                        <summary class="cursor-pointer text-sm font-semibold text-gray-700">Missing previous reading dates</summary>
                        <div class="mt-4 max-w-sm">
                            <x-form.input-label for="bulk-previous-date" value="Previous date (where not set)" class="mb-2" :info="__('Enter the actual date of the previous readings where not set. Existing measured dates remain unchanged.')" />
                            <x-form.date-input id="bulk-previous-date" name="" x-model="previousDate" @input="applyPreviousDate()" :max-date="today()->toDateString()" />
                        </div>
                    </details>
                @endif

                <div class="lg:flex lg:items-start lg:gap-4">

                <div class="min-w-0 flex-1 overflow-hidden rounded-xl border border-gray-100 bg-white shadow-lg">

                    @canany(['super-admin', 'utilities.manage meters'])
                        <label x-show="manageMeters" x-cloak class="flex items-center gap-2 border-b border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-600 md:hidden"><x-form.checkbox x-bind:checked="allSelected" x-bind:indeterminate="selectedIds.length > 0 && !allSelected" @change="toggleAllMeters($event.target.checked)" />Select all</label>
                    @endcanany

                    <div class="md:overflow-x-auto" role="region" aria-label="Water meter readings">

                        <table class="w-full text-left md:min-w-[760px]">

                            <thead class="hidden bg-gray-50 md:table-header-group"><tr class="border-b border-gray-200">
                                <th class="w-12 px-4 py-3" x-show="manageMeters">
                                    @canany(['super-admin', 'utilities.manage meters'])
                                        <x-form.checkbox aria-label="Select all water meters" x-bind:checked="allSelected" x-bind:indeterminate="selectedIds.length > 0 && !allSelected" @change="toggleAllMeters($event.target.checked)" />
                                    @endcanany
                                </th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wider text-gray-500">Unit / Room</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">Last reading</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wider text-indigo-600">{{ $currentMonthLabel }} reading (m³)</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">Usage</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wider text-gray-500">Status</th>
                                <th x-show="manageMeters" class="px-4 py-3 text-xs font-semibold uppercase tracking-wider text-gray-500">Action</th>
                            </tr></thead>

                            <template x-for="node in pagedHierarchy" :key="node.key">

                                <tbody class="block border-b border-gray-100 last:border-b-0 md:table-row-group" x-data="{ row: readingRow(node) }"
                                    :class="!row ? (node.level === 0 ? 'bg-indigo-50' : 'bg-gray-50') : (checkRowId === row.id ? 'bg-indigo-50/70' : 'bg-white')">

                                    <tr class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 px-3 py-2 md:table-row md:p-0" :class="row ? 'cursor-pointer hover:bg-indigo-50/50' : ''"
                                        @click="if (row && !$event.target.closest('input, button, label, a, select, [role=listbox]')) openCheck(row)">

                                        <td class="hidden px-4 py-3 md:table-cell" x-show="manageMeters">
                                            @canany(['super-admin', 'utilities.manage meters'])
                                                <template x-if="row"><x-form.checkbox x-model="selectedIds" x-bind:value="row.id" x-bind:aria-label="'Select ' + row.label" /></template>
                                            @endcanany
                                        </td>

                                        <td class="min-w-0 md:py-3 md:pr-4" x-bind:class="row ? '' : 'col-span-2'" x-bind:colspan="row ? 1 : (manageMeters ? 6 : 5)" :style="{ paddingLeft: (node.level * 12) + 'px' }">
                                            <div class="flex min-w-0 items-start gap-2 md:pl-4">
                                                @canany(['super-admin', 'utilities.manage meters'])
                                                    <template x-if="manageMeters && row"><x-form.checkbox class="mt-1 md:hidden" x-model="selectedIds" x-bind:value="row.id" x-bind:aria-label="'Select ' + row.label" /></template>
                                                @endcanany
                                                <template x-if="!row">
                                                    <p class="text-sm text-slate-900" :class="node.level === 0 ? 'font-bold' : 'font-semibold'"><span x-text="node.label"></span> <span class="text-xs font-normal text-gray-400" x-show="!node.rowId && node.level > 0">- No meter configured</span></p>
                                                </template>
                                                <template x-if="row">
                                                    <button type="button" class="min-w-0 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="openCheck(row)" :aria-label="'Details for ' + row.location">
                                                        <span class="block break-words text-sm font-semibold text-slate-900" x-text="node.label"></span>
                                                        <span class="block text-xs text-gray-500" x-show="row.meter || manageMeters" x-text="(row.meter ? 'Meter ' + row.meter : 'No meter number') + (manageMeters ? (row.setupStatus === 'unconfirmed' ? ' · Unconfirmed' : ' · Active') : '')"></span>
                                                        {{-- Phones: last reading, usage and status under the name. --}}
                                                        <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs tabular-nums text-gray-500 md:hidden">
                                                            <span x-text="'Last ' + ((row.previous ?? '') === '' ? '—' : row.previous) + (calculation(row).usage !== null ? ' · ' + calculation(row).usage + ' m³' : '')"></span>
                                                            <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold uppercase" :class="rowBadge(row).classes" x-text="rowBadge(row).label"></span>
                                                        </span>
                                                    </button>
                                                </template>
                                            </div>
                                        </td>

                                        <td class="hidden px-4 py-3 text-right text-sm tabular-nums md:table-cell" x-show="row">
                                            <template x-if="row"><div>
                                                <p class="text-slate-700" x-text="(row.previous ?? '') === '' ? '—' : row.previous"></p>
                                                <p class="text-xs" x-show="row.previousDate" :class="(row.monthPrevious ?? '') === '' && (row.previous ?? '') !== '' ? 'text-amber-700' : 'text-gray-500'"
                                                    :title="(row.monthPrevious ?? '') === '' && (row.previous ?? '') !== '' ? '{{ $previousMonthLabel }} not entered' : ''" x-text="formatReadingDate(row.previousDate)"></p>
                                            </div></template>
                                        </td>

                                        <td class="md:px-4 md:py-3" x-show="row">
                                            <template x-if="row"><div class="flex items-center gap-2">
                                                <div class="w-28 shrink-0 md:w-36"><x-form.text-input type="number" inputmode="decimal" enterkeyhint="next" min="0" step="0.001" class="w-full" x-model="row.current"
                                                    x-bind:class="rowStatus(row) === 'check' ? '!border-rose-300' : (rowStatus(row) === 'unclear' ? '!border-amber-300' : (row.scan && row.scan.value === row.current ? '!border-indigo-300 !bg-indigo-50' : ''))"
                                                    x-bind:disabled="row.locked" x-bind:aria-label="'Current reading for ' + row.location" placeholder="Enter reading" data-reading-field @keydown.enter.prevent.stop="nextField($event)" /></div>
                                                <x-utilities.reading-save-status />
                                                @if($smartScan['enabled'] && $smartScan['available'])
                                                    <x-utilities.reading-camera />
                                                @endif
                                            </div></template>
                                        </td>

                                        <td class="hidden px-4 py-3 text-right text-sm tabular-nums md:table-cell" x-show="row">
                                            <template x-if="row"><div>
                                                <p class="font-semibold" :class="rowStatus(row) === 'check' ? 'text-rose-700' : 'text-slate-900'" x-text="calculation(row).usage !== null ? calculation(row).usage + ' m³' : '—'"></p>
                                                <p class="text-xs text-gray-500" x-show="calculation(row).amount !== null" x-text="money(calculation(row).amount ?? 0)"></p>
                                            </div></template>
                                        </td>

                                        <td class="hidden px-4 py-3 md:table-cell" x-show="row">
                                            <template x-if="row"><span class="inline-block whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-bold uppercase" :class="rowBadge(row).classes" x-text="rowBadge(row).label"></span></template>
                                        </td>

                                        <td class="col-span-2 md:table-cell md:px-4 md:py-3" x-show="manageMeters && row">
                                            <template x-if="row"><div class="flex flex-wrap items-center gap-2">
                                                @canany(['super-admin', 'utilities.reading history'])
                                                <a x-show="row.chargeUrl" x-bind:href="row.chargeUrl" class="text-xs text-indigo-600 hover:underline">Charge details</a>
                                                @endcanany
                                                @canany(['super-admin', 'utilities.manage meters'])
                                                <a x-bind:href="row.editUrl" class="inline-flex shrink-0 p-2 text-indigo-600 hover:text-indigo-900 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors" title="Edit water meter setup" x-bind:aria-label="'Edit ' + row.label">
                                                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                                </a>
                                                <button type="button" class="inline-flex shrink-0 p-2 text-red-600 hover:text-red-900 bg-red-50 hover:bg-red-100 rounded-lg transition-colors" title="Delete water meter setup" x-bind:aria-label="'Delete ' + row.label"
                                                    @click="$dispatch('open-reading-meter-delete', { actionUrl: row.deleteUrl, label: row.label })">
                                                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                </button>
                                                @endcanany
                                            </div></template>
                                        </td>

                                    </tr>

                                </tbody>

                            </template>

                            <tbody x-show="pagedHierarchy.length === 0"><tr><td x-bind:colspan="manageMeters ? 7 : 5" class="px-6 py-12 text-center text-sm text-gray-500" x-text="filterTerm || statusFilter !== 'all' ? 'No meters match.' : 'No managed properties or units found.'"></td></tr></tbody>

                        </table>

                    </div>

                    <div x-show="pageCount > 1" x-cloak class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-4 py-3 text-sm text-gray-600">
                        <span>Page <strong class="text-slate-900" x-text="Math.min(page, pageCount)"></strong> of <strong x-text="pageCount"></strong> &middot; <span x-text="filteredGroups.length"></span> units</span>
                        <div class="flex items-center gap-2">
                            <x-form.secondary-button type="button" x-bind:disabled="page <= 1" @click="goToPage(page - 1); $el.closest('.rounded-xl').scrollIntoView({ block: 'start' })">Previous</x-form.secondary-button>
                            <x-form.secondary-button type="button" x-bind:disabled="page >= pageCount" @click="goToPage(page + 1); $el.closest('.rounded-xl').scrollIntoView({ block: 'start' })">Next</x-form.secondary-button>
                        </div>
                    </div>

                </div>

                <x-utilities.reading-check-panel :earlier-month-label="$earlierMonthLabel" :previous-month-label="$previousMonthLabel" :current-month-label="$currentMonthLabel" :smart-scan="$smartScan" />

                </div>

                <div class="sticky bottom-0 z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-lg pb-[max(0.75rem,env(safe-area-inset-bottom))]">

                    <div class="text-sm text-gray-600"><strong class="text-slate-900" x-text="changedCount"></strong> readings not saved yet <span class="ml-2 text-xs text-gray-500" x-show="draftRetained">Kept in this tab until you save</span></div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm text-gray-500" x-show="selectedIds.length" x-text="selectedIds.length + ' selected'"></span>
                        @canany(['super-admin', 'utilities.manage meters'])
                        <x-form.secondary-button x-show="manageMeters" type="button" x-bind:disabled="selectedIds.length === 0" @click="$dispatch('open-reading-meters-delete')" class="text-red-600 hover:text-red-700">Delete Selected</x-form.secondary-button>
                        @endcanany
                        @canany(['super-admin', 'utilities.generate invoices'])
                            <x-form.primary-button type="submit" form="water-invoice-preview-form" loading="loading" x-show="manageMeters" disabled-when="hasChanges" title="Save readings first. The preview uses saved readings for this billing month.">Preview Invoices</x-form.primary-button>
                        @endcanany
                        <x-form.secondary-button x-show="hasChanges || draftRetained" @click="if (window.confirm('Discard unsaved readings for this month and restore saved values?')) discardDraft()">Discard draft</x-form.secondary-button>
                        <x-form.primary-button type="submit" loading="loading">Save Readings</x-form.primary-button>
                    </div>

                </div>

                <p class="text-xs text-gray-500">Save as you go; blank meters stay open for later. Invoices are made under Manage meters.</p>

            </x-form.form>

            @if($invoicePreview ?? null)

                <x-utilities.invoice-preview :preview="$invoicePreview" :token="$invoicePreviewToken" :manager="$manager" :tariff-updates="$tariffUpdates ?? []" />

            @endif

            @canany(['super-admin', 'utilities.manage meters'])
            <x-modals.confirmation-modal id="reading-meters-delete" title="Delete Selected Water Meter Setups">

                <x-form.form method="DELETE" action="{{ route('admin.utilities.readings.meters.delete') }}" :autofocus="false" @submit.capture="submitting = true" class="p-6">

                    <x-form.text-input type="hidden" name="management_user_id" :value="$manager->id" />

                    <x-form.text-input type="hidden" name="month" :value="$month" />

                <x-form.text-input type="hidden" name="building" x-bind:value="selectedProperty" />

                    <x-form.text-input type="hidden" name="selected_services" x-bind:value="JSON.stringify(selectedIds)" />

                    <x-form.text-input type="hidden" name="readings" x-bind:value="payload" />

                    <x-form.text-input type="hidden" name="reading_date" x-bind:value="readingDate" />

                    <p class="text-sm text-gray-700">Delete <strong x-text="selectedIds.length"></strong> selected water meter setups?</p>

                    <ul class="mt-3 max-h-48 overflow-y-auto space-y-1 text-sm text-gray-600">

                        <template x-for="meter in selectedMeters" :key="meter.id"><li x-text="meter.location + ' ? ' + meter.label"></li></template>

                    </ul>

                    <p class="mt-3 text-sm text-gray-500">Properties, units, rooms and reading history will be kept. Unsaved readings for other meters will be retained. Connected child services must also be selected or unlinked first.</p>

                    <div class="mt-6 flex justify-end gap-2">

                        <x-form.secondary-button type="button" @click="$dispatch('close-reading-meters-delete')">Cancel</x-form.secondary-button>

                        <x-form.primary-button type="submit" loading="loading" class="bg-red-600 hover:bg-red-700 focus:bg-red-700 focus:ring-red-500">Delete Selected</x-form.primary-button>

                    </div>

                </x-form.form>

            </x-modals.confirmation-modal>

            <x-modals.confirmation-modal id="reading-meter-delete" title="Delete Water Meter Setup">

                <div x-data="{ targetAction: '', serviceLabel: '' }" @open-reading-meter-delete.window="targetAction = $event.detail.actionUrl; serviceLabel = $event.detail.label">

                    <x-form.form method="DELETE" x-bind:action="targetAction" :autofocus="false" @submit.capture="submitting = true" class="p-6">

                        <x-form.text-input type="hidden" name="management_user_id" :value="$manager->id" />

                        <x-form.text-input type="hidden" name="return_to" value="readings" />

                        <x-form.text-input type="hidden" name="month" :value="$month" />

                <x-form.text-input type="hidden" name="building" x-bind:value="selectedProperty" />

                        <x-form.text-input type="hidden" name="readings" x-bind:value="payload" />

                        <x-form.text-input type="hidden" name="reading_date" x-bind:value="readingDate" />

                        <p class="text-sm text-gray-700">Delete <strong x-text="serviceLabel"></strong> from water meter setup?</p>

                        <p class="mt-2 text-sm text-gray-500">The property, unit or room and existing history will be kept. Unsaved readings for other meters will be retained. Remove child meter connections before deleting a parent meter.</p>

                        <div class="mt-6 flex justify-end gap-2">

                            <x-form.secondary-button type="button" @click="$dispatch('close-reading-meter-delete')">Cancel</x-form.secondary-button>

                            <x-form.primary-button type="submit" loading="loading" class="bg-red-600 hover:bg-red-700 focus:bg-red-700 focus:ring-red-500">Delete Meter Setup</x-form.primary-button>

                        </div>

                    </x-form.form>

                </div>

            </x-modals.confirmation-modal>
            @endcanany

        </div>

    </div>

</x-app-layout>

