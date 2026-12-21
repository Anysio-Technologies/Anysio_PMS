@props(['earlierMonthLabel', 'previousMonthLabel', 'currentMonthLabel', 'smartScan' => []])
{{--
    One meter's details, opened from the chevron in its row, so the rows stay one line: the photo check, earlier readings,
    meter event, provider bill and invoice. Beside the list on large screens; a bottom sheet on phones, which shakes on a
    click outside it and closes only with its X or Close button.
--}}
<div x-show="checkRow" x-cloak class="fixed inset-0 z-40 bg-slate-900/40 lg:hidden" @click="shakeCheck()" aria-hidden="true"></div>
<template x-for="row in (checkRow ? [checkRow] : [])" :key="row.id">
    <aside role="dialog" aria-labelledby="reading-check-title"
        class="fixed inset-x-0 bottom-0 z-50 max-h-[85vh] space-y-4 overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl pb-[max(1.25rem,env(safe-area-inset-bottom))]
            lg:sticky lg:top-4 lg:z-10 lg:w-96 lg:max-h-[calc(100vh-7rem)] lg:shrink-0 lg:rounded-xl lg:border lg:border-gray-100 lg:shadow-lg"
        :class="checkShake ? 'animate-shake' : ''">

        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="reading-check-title" class="break-words text-lg font-bold text-slate-900" x-text="row.location"></h2>
                <p class="text-xs text-gray-500" x-text="row.meter ? 'Meter ' + row.meter : 'No meter number'"></p>
            </div>
            <button type="button" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-gray-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="closeCheck()" aria-label="Close">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div x-show="statusMessage(row)" class="rounded-lg border p-3 text-sm" role="status"
            :class="rowStatus(row) === 'check' ? 'border-rose-200 bg-rose-50 text-rose-800' : 'border-amber-200 bg-amber-50 text-amber-900'">
            <p class="text-xs font-bold uppercase tracking-wider" x-text="rowBadge(row).label"></p>
            <p class="mt-1 break-words" x-text="statusMessage(row)"></p>
        </div>

        <div>
            <x-form.input-label value="{{ $currentMonthLabel }} reading (m³)" class="mb-2" />
            <div class="flex items-center gap-2">
                <x-form.text-input type="number" inputmode="decimal" min="0" step="0.001" class="min-w-0 flex-1" x-model="row.current" x-bind:disabled="row.locked" x-bind:aria-label="'Current reading for ' + row.location" placeholder="Enter reading" />
                <x-utilities.reading-save-status />
                @if(($smartScan['enabled'] ?? false) && ($smartScan['available'] ?? false))
                    <x-utilities.reading-camera />
                @endif
            </div>
        </div>

        <x-utilities.smart-scan-row />

        <dl class="divide-y divide-gray-100 text-sm tabular-nums">
            <div class="flex justify-between gap-3 py-1.5"><dt class="text-gray-500">{{ $earlierMonthLabel }} reading</dt><dd class="text-right"><span x-text="(row.earlierPrevious ?? '') === '' ? '—' : row.earlierPrevious"></span> <span class="block text-xs text-gray-500" x-show="row.earlierPreviousDate" x-text="formatReadingDate(row.earlierPreviousDate)"></span></dd></div>
            <div class="flex justify-between gap-3 py-1.5"><dt class="text-gray-500">{{ $previousMonthLabel }} reading</dt><dd class="text-right"><span x-text="(row.monthPrevious ?? '') === '' ? '—' : row.monthPrevious"></span> <span class="block text-xs text-gray-500" x-show="row.monthPreviousDate" x-text="formatReadingDate(row.monthPreviousDate)"></span></dd></div>
            <div class="flex justify-between gap-3 py-1.5"><dt class="font-semibold text-slate-900">This month</dt><dd class="font-semibold text-slate-900" x-text="(row.current ?? '') === '' ? '—' : row.current"></dd></div>
            <div class="flex justify-between gap-3 py-1.5" x-show="calculation(row).usage !== null"><dt class="text-gray-500">Usage</dt><dd class="font-semibold text-slate-900"><span x-text="calculation(row).usage"></span> m³<span x-show="calculation(row).amount !== null" x-text="' · ' + money(calculation(row).amount ?? 0)"></span></dd></div>
        </dl>
        {{-- No reading last month: say which reading this month's usage starts from. --}}
        <p class="text-xs text-amber-700" x-show="(row.monthPrevious ?? '') === '' && (row.previous ?? '') !== ''" x-text="'{{ $previousMonthLabel }} not entered. Usage starts from ' + row.previous + (row.previousDate ? ' (' + formatReadingDate(row.previousDate) + ')' : '')"></p>

        <template x-if="row.events?.length"><div><x-form.input-label value="Meter event" class="mb-2" /><x-form.input-select :options="['' => 'No meter event']" disabled-when="row.locked" x-effect="options = [{ value: '', label: 'No meter event' }, ...row.events.map(e => ({ value: e.id, label: e.type + ' - ' + e.event_date }))]; selectedValues = [row.eventId || '']" @change="if ($event.detail) row.eventId = $event.detail.value || ''" /></div></template>

        <template x-if="profile(row)?.calculation === 'actual_bill'"><div class="space-y-2"><x-form.input-label value="Provider bill" /><x-form.text-input type="number" min="0" step="0.01" x-model="row.billAmount" x-bind:disabled="row.locked" placeholder="Provider bill amount (RM)" aria-label="Provider bill amount" /><x-form.text-input x-model="row.billReference" x-bind:disabled="row.locked" placeholder="Provider bill reference" aria-label="Provider bill reference" /></div></template>

        <div x-show="manageMeters" x-cloak class="space-y-2 text-xs text-gray-500">
            <p><span x-text="profile(row)?.label || 'No tariff assigned'"></span> · <span x-text="profile(row)?.kind === 'custom' ? 'Landlord-configured charges' : 'Official reference: ' + (profile(row)?.verification_status || 'unverified')"></span></p>
            <label x-show="needsRecalculation(row)" class="flex gap-2"><x-form.checkbox x-model="row.reprice" @change="if (row.reprice) row.rate = ''" />Recalculate using the assigned effective tariff</label>
            @canany(['super-admin', 'utilities.reading history'])
                <a x-show="row.chargeUrl" x-bind:href="row.chargeUrl" class="inline-flex font-medium text-indigo-600 hover:text-indigo-900">Charge details</a>
            @endcanany
        </div>

        <p class="flex flex-wrap items-center gap-1 text-sm font-semibold text-indigo-600" x-show="row.invoiced">
            <span x-text="row.invoiceNo ? 'Invoice generated:' : 'Invoice generated'"></span>
            @canany(['super-admin', 'invoice.view invoice'])
                <button type="button" x-show="row.invoiceDocumentUrl" @click="window.openLeaseInvoiceDocument(row.invoiceDocumentUrl, 'Invoice: ' + row.invoiceNo)"
                    class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline" x-text="row.invoiceNo"></button>
            @endcanany
            <span x-show="!row.invoiceDocumentUrl" x-text="row.invoiceNo"></span>
        </p>

        <div class="flex flex-wrap justify-end gap-2 border-t border-gray-100 pt-4">
            <x-form.secondary-button type="button" @click="closeCheck()">Close</x-form.secondary-button>
            <x-form.primary-button type="button" x-show="nextCheckRow" @click="openNextCheck()">Next to check</x-form.primary-button>
        </div>
    </aside>
</template>
