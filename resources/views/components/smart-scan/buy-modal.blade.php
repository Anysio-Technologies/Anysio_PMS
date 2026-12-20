@props(['offer'])
{{-- BUY NOW confirmation box: price, today's amount, the tick box, Confirm. Rendered once per page (@once), only when buying is possible. --}}
@if(($offer['state'] ?? null) === 'buy')
@once
    <x-modal name="smart-scan-buy" :shake-on-backdrop="true" maxWidth="md" focusable>
        <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-6 py-5">
            <div>
                <h2 class="text-lg font-semibold text-slate-900">{{ __('Buy Smart Scan') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('You get an invoice to pay. Smart Scan turns on once Anysio approves your payment.') }}</p>
            </div>
            <button type="button" @click="$dispatch('close-modal', 'smart-scan-buy')" class="rounded-full p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" aria-label="{{ __('Close') }}">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>
        <div class="px-6 py-5">
            <x-smart-scan.quote :quote="$offer['quote']" :package-name="$offer['package_name'] ?? null" />
            <x-smart-scan.agree-form class="mt-5 space-y-4">
                <div class="flex justify-end gap-3">
                    <x-form.secondary-button type="button" @click="$dispatch('close-modal', 'smart-scan-buy')">{{ __('Cancel') }}</x-form.secondary-button>
                    <x-form.primary-button loading="loading">{{ __('Confirm and get invoice') }}</x-form.primary-button>
                </div>
            </x-smart-scan.agree-form>
        </div>
    </x-modal>
@endonce
@endif
