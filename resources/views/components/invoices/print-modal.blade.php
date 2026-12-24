{{-- Print All Invoices: pick a period, take out invoices with X, download the rest as PDF files in one zip. Behaviour: resources/js/invoice-print.js. --}}
@php($printConfig = [
    'listUrl' => route('admin.invoices.print-list'),
    'documentsUrl' => route('admin.invoices.print-documents'),
    'batchSize' => \App\Services\InvoicePrintService::BATCH_SIZE,
])
<div x-data="invoicePrint(@js($printConfig))" x-effect="filters.from; filters.to; applyFilters()">
    <x-modal name="print-invoices" maxWidth="7xl" :shake-on-backdrop="true">
        <div x-init="$watch('show', value => { if (!value) return close(); open(); $nextTick(() => $refs.printTitle.focus()); })"
            role="dialog" aria-modal="true" aria-labelledby="print-invoices-title">
            <div class="flex items-start justify-between gap-3 border-b px-4 py-5 sm:px-8">
                <div>
                    <h2 id="print-invoices-title" x-ref="printTitle" tabindex="-1" class="text-lg font-bold text-slate-900 focus:outline-none">Print All Invoices</h2>
                    <p class="mt-1 text-sm text-gray-500">Each invoice becomes a PDF in its own format. All of them download in one zip file.</p>
                </div>
                <button type="button" @click="$dispatch('close')" class="text-gray-400 transition-colors hover:text-gray-600" aria-label="Close Print All Invoices">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="px-4 py-4 sm:px-8">
                <fieldset :disabled="downloading" class="flex flex-wrap items-end gap-3">
                    <div class="w-[calc(50%-0.375rem)] sm:w-44">
                        <x-form.input-label for="print_from" value="Invoice Date From" class="mb-1" />
                        <x-form.date-input id="print_from" name="print_from" x-model="filters.from" :disable-mobile="true" />
                    </div>
                    <div class="w-[calc(50%-0.375rem)] sm:w-44">
                        <x-form.input-label for="print_to" value="Invoice Date To" class="mb-1" />
                        <x-form.date-input id="print_to" name="print_to" x-model="filters.to" :disable-mobile="true" />
                    </div>
                    <p x-show="loaded && !error" x-cloak class="py-2 text-sm text-slate-600 sm:ml-auto" aria-live="polite">
                        <span class="font-semibold text-slate-900" x-text="chosen.length"></span> to print<template x-if="removedHere">
                            <span>, <span x-text="removedHere"></span> removed
                                <button type="button" @click="restoreAll()" class="ml-1 font-semibold text-indigo-600 hover:text-indigo-800 hover:underline">Put back</button></span>
                        </template>
                    </p>
                </fieldset>

                <p x-show="total > invoices.length" x-cloak class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                    This period has <span x-text="total"></span> invoices. Only the first <span x-text="invoices.length"></span> are listed. Choose a shorter period to print the rest.
                </p>
                <p x-show="withoutFormat" x-cloak class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                    <span x-text="withoutFormat"></span> invoice(s) in this period have no invoice format, so they cannot be printed and are not listed.
                </p>

                <div x-show="error" x-cloak role="alert" class="py-6 text-sm text-red-700">
                    <p x-text="error"></p>
                    <button type="button" @click="load()" class="mt-2 underline">Retry</button>
                </div>

                <div x-show="!error" class="mt-4 min-h-[16rem] overflow-auto rounded-lg border border-gray-200" style="max-height: calc(100dvh - 24rem)" :aria-busy="loading">
                    <table class="w-full min-w-[760px] divide-y divide-gray-200 text-left">
                        <thead class="sticky top-0 z-10 bg-gray-50">
                            <tr>
                                <x-table.th name="Invoice No" />
                                <x-table.th name="Invoice Date" />
                                <x-table.th name="Billed To" />
                                <x-table.th name="Total (RM)" />
                                <x-table.th name="Status" />
                                <th class="sticky right-0 bg-gray-50 px-4 py-4 text-xs font-semibold uppercase text-gray-500">Remove</th>
                            </tr>
                        </thead>
                        <tbody x-show="loading" x-cloak>
                            <tr><td colspan="6"><x-loading-skeleton variant="table-rows" :columns="6" label="Loading invoices..." /></td></tr>
                        </tbody>
                        <tbody x-show="!loading" class="divide-y divide-gray-200 bg-white">
                            <template x-for="invoice in chosen" :key="invoice.id">
                                <tr class="text-sm">
                                    <td class="whitespace-nowrap px-6 py-3">
                                        <button type="button" @click="window.openLeaseInvoiceDocument(invoice.document_url, 'Invoice: ' + invoice.invoice_no)"
                                            :disabled="downloading" class="font-bold text-indigo-600 hover:underline disabled:no-underline" x-text="invoice.invoice_no"></button>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-600" x-text="invoice.date"></td>
                                    <td class="px-6 py-3"><span class="block font-medium text-slate-900" x-text="invoice.billed_to"></span><span class="block text-xs text-slate-500" x-text="invoice.place"></span></td>
                                    <td class="whitespace-nowrap px-6 py-3 tabular-nums text-slate-900" x-text="invoice.total_amount"></td>
                                    <td class="px-6 py-3">
                                        <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-bold uppercase" x-text="invoice.status"
                                            :class="{ paid: 'bg-emerald-100 text-emerald-800 border-emerald-200', partial: 'bg-blue-100 text-blue-800 border-blue-200', overdue: 'bg-rose-100 text-rose-800 border-rose-200' }[invoice.status] || 'bg-amber-100 text-amber-800 border-amber-200'"></span>
                                    </td>
                                    <td class="sticky right-0 bg-white px-4 py-3">
                                        <button type="button" @click="remove(invoice.id)" :disabled="downloading" :aria-label="'Do not print ' + invoice.invoice_no" title="Do not print this invoice"
                                            class="rounded-md p-1.5 text-gray-400 transition-colors hover:bg-red-50 hover:text-red-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-40">
                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="loaded && !chosen.length" x-cloak>
                                <td colspan="6" class="px-6 py-12 text-center text-sm text-slate-500"
                                    x-text="removedHere ? 'You removed every invoice in this period.' : 'No invoices in this period. Choose other dates.'"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 border-t bg-gray-50 px-4 py-4 sm:px-8">
                <div x-show="downloading" x-cloak class="w-full sm:mr-auto sm:w-96" aria-live="polite">
                    <div class="h-2 overflow-hidden rounded-full bg-gray-200" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="progress">
                        <div class="h-full rounded-full bg-indigo-600 transition-all" :style="`width: ${progress}%`"></div>
                    </div>
                    <p class="mt-1.5 text-xs text-slate-600">Preparing invoice <span x-text="Math.min(done + 1, chosen.length)"></span> of <span x-text="chosen.length"></span>. Keep this page open.</p>
                </div>
                <x-form.secondary-button type="button" @click="downloading ? stop() : $dispatch('close')"><span x-text="downloading ? 'Stop' : 'Cancel'">Cancel</span></x-form.secondary-button>
                <x-form.primary-button type="button" loading="downloading" disabled-when="!canDownload" @click="download()">
                    <span x-text="downloading ? 'Preparing' : `Download zip (${chosen.length})`">Download zip</span>
                </x-form.primary-button>
            </div>
        </div>
    </x-modal>
</div>
