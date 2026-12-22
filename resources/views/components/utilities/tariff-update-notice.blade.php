@props(['updates'])
{{-- Saved readings that still use an earlier tariff. The button submits #water-tariff-update-form, so it also works inside the preview's own form. --}}
@php
    $count = count($updates);
    // Lower readings saved before they could be billed as a credit have no amount until they are recalculated.
    $lower = collect($updates)->filter(fn ($update) => (float) $update['row']['current'] < (float) $update['row']['previous'] && !$update['row']['eventId'])->count();
@endphp
<div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="status">
    <div class="min-w-0 flex-1 basis-72 space-y-1">
        @if($lower)<p class="font-semibold">{{ $count }} saved {{ \Illuminate\Support\Str::plural('reading', $count) }} {{ $count === 1 ? 'needs' : 'need' }} recalculating</p>
        <p>{{ $lower }} {{ $lower === 1 ? 'is' : 'are' }} lower than the last reading and will be billed as a credit. Check {{ $lower === 1 ? 'it' : 'them' }} first.</p>
        @else<p class="font-semibold">{{ $count }} saved {{ \Illuminate\Support\Str::plural('reading', $count) }} still {{ $count === 1 ? 'uses' : 'use' }} an earlier tariff</p>@endif
        <p>The tariff that applies now is <strong>{{ collect($updates)->pluck('tariff')->unique()->implode(', ') }}</strong>. Recalculate to use it. The readings and their dates stay the same, and invoices already generated do not change.</p>
    </div>
    <x-form.primary-button type="submit" form="water-tariff-update-form" loading="loading" disabled-when="hasChanges" title="Save or discard your unsaved readings first.">Recalculate {{ $count }} {{ \Illuminate\Support\Str::plural('Reading', $count) }}</x-form.primary-button>
</div>
