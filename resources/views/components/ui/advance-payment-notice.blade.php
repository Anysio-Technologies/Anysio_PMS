@props(['expiresAt', 'invoiceId', 'floating' => true])
@php
    // A Smart Scan add-on invoice is not an advance payment for the package.
    $smartScanInvoice = \App\Models\Invoice::whereKey($invoiceId)->value('type') === \App\Models\Invoice::TYPE_SMART_SCAN;
@endphp
<x-ui.login-notice :title="$smartScanInvoice ? __('Smart Scan invoice to pay') : __('Advance payment available')" :storage-key="'anysio.advance-payment.'.auth()->id().'.'.$invoiceId" :floating="$floating">
    <x-slot name="icon">
        <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" />
            <path stroke-linecap="round" stroke-linejoin="round" d="m8 16 2.5 2.5L16 13" />
        </svg>
    </x-slot>
    <x-slot name="summary">
        {{ __('Subscription expires on') }} <time datetime="{{ $expiresAt->toDateString() }}" class="font-semibold text-indigo-700">{{ $expiresAt->format('d/m/Y') }}</time>
    </x-slot>
    <p class="text-sm leading-6 text-gray-600">{{ $smartScanInvoice ? __('Pay your Smart Scan invoice to turn Smart Scan on.') : __('You can make an advance payment for your subscription before it expires.') }}</p>
    <div role="status" class="flex items-center justify-between gap-3 rounded-lg bg-indigo-50 px-3 py-2.5 text-sm">
        <span class="text-gray-600">{{ __('Subscription expires on') }}</span>
        <time datetime="{{ $expiresAt->toDateString() }}" class="font-semibold text-indigo-700">{{ $expiresAt->format('d/m/Y') }}</time>
    </div>
    <x-form.primary-button type="button" class="w-full justify-center" @click="$dispatch('open-subscription-payment')">{{ $smartScanInvoice ? __('Pay Smart Scan Invoice') : __('Make Advance Payment') }}</x-form.primary-button>
</x-ui.login-notice>
