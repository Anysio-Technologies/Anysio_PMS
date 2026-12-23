@props(['endpoint', 'documentEndpoint', 'places' => false])
{{-- Statement of account and its print window. $places adds the place and payer filters. Behaviour: resources/js/invoice-statement.js. --}}

<div x-data="invoiceStatement(@js($endpoint), @js($documentEndpoint), @js($places))"
    x-effect="filters.from; filters.to; filters.place; filters.payer; applyFilters()">
    <x-modal name="invoice-statement" maxWidth="7xl" :shake-on-backdrop="true">
        <div x-init="$watch('show', value => { if (!value) return closeStatement(); openStatement(); $nextTick(() => $refs.title.focus()); })"
            role="dialog" aria-modal="true" aria-labelledby="statement-modal-title">
            <div class="flex items-center justify-between gap-3 px-4 sm:px-8 py-5 border-b">
                <h2 id="statement-modal-title" x-ref="title" tabindex="-1" class="text-lg font-bold text-slate-900 focus:outline-none">Invoice Statement</h2>
                <button type="button" x-on:click="$dispatch('close')"
                    class="text-gray-400 hover:text-gray-600 transition-colors" aria-label="Close Invoice Statement">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            <div class="min-w-0 min-h-[24rem] overflow-x-hidden overflow-y-auto overscroll-contain px-4 sm:px-8 py-4" style="max-height: calc(100dvh - 10rem)" :aria-busy="statementLoading">
                <x-loading-skeleton variant="statement" label="Loading statement..." x-show="statementLoading &amp;&amp; !loaded" x-cloak />
                <div x-show="loaded" x-cloak class="mb-4 flex flex-wrap items-end gap-3">
                    @if($places)
                        <div class="w-full sm:w-72">
                            <x-form.input-label value="Property / Unit / Room" class="mb-1" />
                            <x-form.input-select x-model="chosen.place" x-effect="options = [{ value: '', label: 'All places' }, ...places]"
                                @change="filters.place = $event.detail?.value ?? ''" :ignore-checkout-or-renew="true" placeholder="All places" />
                        </div>
                        <div class="w-full sm:w-40">
                            <x-form.input-label value="Billed To" class="mb-1" />
                            <x-form.input-select x-model="chosen.payer" @change="filters.payer = $event.detail?.value ?? ''" :ignore-checkout-or-renew="true"
                                :options="['' => 'Everyone', 'owner' => 'Owner', 'tenant' => 'Tenant']" placeholder="Everyone" />
                        </div>
                    @endif
                    <div class="w-[calc(50%-0.375rem)] sm:w-36">
                        <x-form.input-label for="statement_from" value="From" class="mb-1" />
                        <x-form.date-input id="statement_from" name="statement_from" x-model="filters.from" :disable-mobile="true" />
                    </div>
                    <div class="w-[calc(50%-0.375rem)] sm:w-36">
                        <x-form.input-label for="statement_to" value="To" class="mb-1" />
                        <x-form.date-input id="statement_to" name="statement_to" x-model="filters.to" :disable-mobile="true" />
                    </div>
                    <x-form.secondary-button type="button" @click="clearFilters()">Clear</x-form.secondary-button>
                    @canany(['super-admin', 'document template.print'])
                        <div class="flex items-center gap-3 sm:ml-auto">
                            @if($places)<p x-show="!filters.place" class="text-xs text-slate-500">Choose a property, unit or room to print.</p>@endif
                            <x-form.primary-button type="button" x-bind:disabled="!canPrint" @click="openPrint()">Print</x-form.primary-button>
                        </div>
                    @endcanany
                </div>
                <div x-show="error" x-cloak role="alert" class="p-4 text-red-700">
                    <p x-text="error"></p>
                    <button type="button" @click="load(lastUrl)" class="mt-2 underline">Retry</button>
                </div>
                <div x-html="html" @click="navigate($event)" :class="statementLoading && 'opacity-50'"></div>
            </div>
        </div>
    </x-modal>

    @canany(['super-admin', 'document template.print'])
        <x-modal name="invoice-statement-print" maxWidth="7xl" :shake-on-backdrop="true">
            <div role="dialog" aria-modal="true" aria-labelledby="statement-print-title">
                <div class="flex flex-wrap items-end justify-between gap-4 border-b px-4 sm:px-8 py-5">
                    <h2 id="statement-print-title" class="text-lg font-bold text-slate-900">Print Statement</h2>
                    <div class="w-full sm:w-80">
                        <x-form.input-label value="Template" class="mb-1" />
                        <x-form.input-select x-model="print.chosen" x-effect="options = print.templates"
                            @change="chooseTemplate($event.detail?.value)" :ignore-checkout-or-renew="true" placeholder="Choose a template" />
                    </div>
                </div>
                <div class="h-[65vh] overflow-auto bg-gray-200 p-4" :aria-busy="print.loading">
                    <p x-show="print.loading" class="py-24 text-center text-sm text-gray-600">Preparing the statement...</p>
                    <p x-show="print.error" role="alert" class="py-24 text-center text-sm text-red-700" x-text="print.error"></p>
                    <iframe title="Statement preview" sandbox="allow-same-origin" class="mx-auto block border-0" style="width: 210mm; height: 297mm"
                        x-show="print.paper && !print.loading && !print.error" :srcdoc="print.paper" @load="window.documentLayout.resizeDocumentPaper($el)"></iframe>
                </div>
                <div class="flex justify-end gap-3 border-t px-4 sm:px-8 py-4">
                    <x-form.secondary-button type="button" @click="closePrint()">Cancel</x-form.secondary-button>
                    <x-form.primary-button type="button" x-bind:disabled="print.loading || !print.paper || !!print.error" @click="printStatement()">Print</x-form.primary-button>
                </div>
            </div>
        </x-modal>
    @endcanany
</div>
