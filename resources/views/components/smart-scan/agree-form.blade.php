{{-- The tick box and button that buy Smart Scan (SmartScanAddonController@store). Used on the add-on page and in the BUY NOW box. --}}
<x-form.form method="POST" action="{{ route('smart-scan.add-on.store') }}" {{ $attributes->merge(['class' => 'space-y-4']) }}>
    <label class="flex items-start gap-2 text-sm text-gray-700">
        <input type="checkbox" name="agree" value="1" required class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
        <span>{{ __('I agree Smart Scan is billed every month until I turn it off. It turns on after my payment is approved.') }}</span>
    </label>
    {{ $slot }}
</x-form.form>
