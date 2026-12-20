{{-- Super admin: the Smart Scan add-on's monthly price. Saved prices apply to new purchases; bought add-ons keep theirs. --}}
@can('super-admin')
@php
    $smartScanPrice = app(\App\Services\SmartScan\SmartScanAddon::class)->price();
@endphp
<div x-data="{ editing: @js($errors->has('monthly_price')) }">
<x-form.form method="PATCH" action="{{ route('smart-scan.price.update') }}" :autofocus="false"
    @pageshow.window="loading = false"
    class="bg-white border border-gray-200 rounded-lg p-4 sm:p-6 shadow-sm space-y-6">
    <header class="flex items-center justify-between gap-4">
        <div>
            <h3 class="text-md font-medium text-gray-950">{{ __('Smart Scan Add-on Price') }}</h3>
            <p class="mt-0.5 text-sm text-gray-600">{{ __('The monthly price customers pay for Smart Scan. A new price applies to new purchases only; customers who already have it keep the price they agreed to. Leave it unset and nobody can buy Smart Scan.') }}</p>
        </div>
        <x-form.section-edit-button />
    </header>
    <div class="rounded-lg border border-gray-100 bg-gray-50 p-4">
        <x-form.input-label for="smart-scan-price" :value="__('Monthly Price (RM)')" />
        <x-form.text-input id="smart-scan-price" name="monthly_price" type="number" step="0.01" min="0.01" max="100000" required
            :value="old('monthly_price', $smartScanPrice !== null ? number_format($smartScanPrice / 100, 2, '.', '') : '')" x-bind:disabled="!editing" />
        <x-form.input-error :messages="$errors->get('monthly_price')" class="mt-2" />
        @if($smartScanPrice === null)
            <p class="mt-2 text-xs text-amber-700">{{ __('Not set: customers see "Smart Scan is not on sale yet".') }}</p>
        @endif
    </div>
    <div x-show="editing" x-cloak>
        <x-form.primary-button disabledWhen="!editing" loading="loading">{{ __('Save Smart Scan Price') }}</x-form.primary-button>
    </div>
</x-form.form>
</div>
@endcan
