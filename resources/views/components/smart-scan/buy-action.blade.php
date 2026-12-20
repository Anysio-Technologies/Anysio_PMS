@props(['offer'])
{{--
    The next step to get Smart Scan, from SmartScanAddon::offer():
    buy = BUY NOW button that opens the confirmation box, pay = link to pay the waiting invoice, blocked = why not (e.g. staff).
    BUY NOW needs <x-smart-scan.buy-modal> on the page, outside any other modal.
--}}
@php
    $buttonClass = 'inline-flex items-center justify-center rounded-md border border-transparent bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2';
@endphp
@switch($offer['state'] ?? null)
    @case('buy')
        <button type="button" class="{{ $buttonClass }}" @click="$dispatch('close-modal', 'smart-scan-info'); $dispatch('open-modal', 'smart-scan-buy')">{{ __('Buy now') }}</button>
        @break
    @case('pay')
        <a href="{{ route('smart-scan.add-on', ['pay' => 1]) }}" class="{{ $buttonClass }}">{{ __('Pay Smart Scan invoice') }}</a>
        @break
    @case('blocked')
        <p {{ $attributes->merge(['class' => 'text-sm font-semibold text-indigo-700']) }}>{{ $offer['message'] }}</p>
        @break
@endswitch
