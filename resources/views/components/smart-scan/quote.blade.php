@props(['quote', 'packageName' => null])
{{-- What buying Smart Scan costs: today's amount and the new monthly total. $quote comes from SmartScanAddon::quote(). --}}
@php
    $rm = fn (int $sen) => 'RM '.number_format($sen / 100, 2);
    $lastDay = $quote['until']->copy()->subDay()->format('d/m/Y');
@endphp
<dl {{ $attributes->merge(['class' => 'space-y-3 text-sm']) }}>
    @if($quote['with_package'] && $packageName)
        <div class="flex justify-between"><dt class="text-gray-500">{{ $packageName }}</dt><dd>{{ $rm($quote['package_price']) }} / {{ __('month') }}</dd></div>
    @endif
    <div class="flex justify-between"><dt class="text-gray-500">{{ __('Smart Scan') }}</dt><dd>{{ $rm($quote['monthly_price']) }} / {{ __('month') }}</dd></div>
    <div class="flex items-baseline justify-between border-t border-gray-100 pt-3">
        <dt><span class="font-semibold text-gray-900">{{ __('Pay today') }}</span>
            <span class="block text-xs text-gray-500">{{ $quote['from']->format('d/m/Y') }} {{ __('to') }} {{ $lastDay }}@if($quote['days'] < $quote['period_days']), {{ __(':days of :total days', ['days' => $quote['days'], 'total' => $quote['period_days']]) }}@endif</span></dt>
        <dd class="text-xl font-extrabold text-slate-900">{{ $rm($quote['today']) }}</dd>
    </div>
    <div class="flex items-baseline justify-between rounded-lg border border-indigo-100 bg-indigo-50 p-3">
        <dt class="text-indigo-700"><span class="font-semibold">{{ __('From :date', ['date' => $quote['until']->format('d/m/Y')]) }}</span>
            <span class="block text-xs">{{ $quote['with_package'] ? __('Package + Smart Scan on one invoice') : __('Smart Scan, its own monthly invoice') }}</span></dt>
        <dd class="font-bold text-indigo-800">{{ $rm($quote['monthly_total']) }} / {{ __('month') }}</dd>
    </div>
</dl>
