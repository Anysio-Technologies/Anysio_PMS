@props(['smartScan', 'rows' => []])
{{-- Smart Scan (paid add-on): fill water readings from meter photos. Without the add-on the panel is shown locked. --}}
@php
    $sparkles = '<svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.8 15.9 9 18.75l-.8-2.85a4.5 4.5 0 0 0-3.1-3.1L2.25 12l2.85-.8a4.5 4.5 0 0 0 3.1-3.1L9 5.25l.8 2.85a4.5 4.5 0 0 0 3.1 3.1l2.85.8-2.85.8a4.5 4.5 0 0 0-3.1 3.1ZM18.26 8.72 18 9.75l-.26-1.03a3.38 3.38 0 0 0-2.46-2.46L14.25 6l1.03-.26a3.38 3.38 0 0 0 2.46-2.46L18 2.25l.26 1.03a3.38 3.38 0 0 0 2.46 2.46l1.03.26-1.03.26a3.38 3.38 0 0 0-2.46 2.46Z"/></svg>';
    $noNumber = collect($rows)->filter(fn ($row) => trim((string) ($row['meter'] ?? '')) === '');
    $sameNumber = collect($rows)->groupBy(fn ($row) => \App\Services\SmartScan\MeterReading::plainSerial($row['meter'] ?? ''))
        ->filter(fn ($group, $number) => $number !== '' && $group->count() > 1);
@endphp
@if(!$smartScan['enabled'])
    <section class="flex flex-wrap items-center gap-5 rounded-xl border border-gray-200 bg-gray-50 p-5" aria-labelledby="smart-scan-title">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-gray-200 text-gray-600"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>
        <div class="min-w-0 flex-1 basis-80 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-xs font-bold uppercase tracking-wider text-indigo-700">{!! $sparkles !!} Smart Scan</span>
                <span class="rounded-full border border-gray-300 px-2 py-0.5 text-xs font-bold uppercase text-gray-600">Add-on</span>
            </div>
            <h2 id="smart-scan-title" class="text-base font-semibold text-gray-900">Fill readings from meter photos</h2>
            <p class="text-sm text-gray-600">Upload one photo per meter, or take it from each meter's row. Smart Scan reads the numbers and the meter number, fills the readings in and marks the ones to check. You keep the final say.</p>
        </div>
        <p class="text-sm font-semibold text-indigo-700">Ask Anysio to turn on Smart Scan for your account.</p>
    </section>
@else
    <section class="space-y-4 rounded-xl border border-indigo-200 bg-white p-5 shadow-sm" aria-labelledby="smart-scan-title">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <span class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-xs font-bold uppercase tracking-wider text-indigo-700">{!! $sparkles !!} Smart Scan</span>
                <h2 id="smart-scan-title" class="text-base font-semibold text-gray-900">Fill readings from meter photos</h2>
            </div>
            <div class="flex items-center gap-3"><p class="text-sm text-gray-600">Drop all photos here, or use the camera button in a meter's row.</p>
                <button type="button" x-show="scanPanelOpen" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-gray-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="scanPanelOpen = false" aria-label="Close photo upload"><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg></button></div>
        </div>
        @if(!$smartScan['available'])
            <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">Smart Scan cannot read photos right now. Type the readings as usual.</p>
        @else
            <div class="flex flex-wrap items-center gap-4 rounded-xl border border-indigo-200 bg-indigo-50 p-4">
                <div class="min-w-0 flex-1 basis-72 space-y-1">
                    <h3 class="text-sm font-semibold text-gray-900">Walking the building? Use Walk Round</h3>
                    <p class="text-sm text-gray-700">Choose the building, then take one photo per meter: the next meter opens straight away. Photos are kept on your phone, read in the background and each reading is saved as soon as it is read.</p>
                    <p class="text-sm font-semibold text-indigo-700" x-show="walkOrder.length" x-cloak x-text="'Walk Round in progress: ' + walkCount('saved') + ' of ' + walkOrder.length + ' saved' + (walkCheckRows.length ? ', ' + walkCheckRows.length + ' to check' : '') + '.'"></p>
                </div>
                <x-form.primary-button type="button" @click="openWalk()"><span x-text="walkOrder.length ? 'Continue Walk Round' : 'Start Walk Round'">Start Walk Round</span></x-form.primary-button>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed p-6 text-center transition focus-within:ring-2 focus-within:ring-indigo-500"
                    :class="scanDragging ? 'border-indigo-500 bg-indigo-50' : 'border-indigo-300 bg-indigo-50/40'"
                    @dragover.prevent="scanDragging = true" @dragleave.prevent="scanDragging = false" @drop.prevent="scanDragging = false; scanFiles($event.dataTransfer.files)">
                    <span class="flex h-11 w-11 items-center justify-center rounded-full bg-indigo-100 text-indigo-600"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8a2 2 0 0 1 2-2h2l1.5-2h7L17 6h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><circle cx="12" cy="13" r="3.5"/></svg></span>
                    <span class="text-sm font-semibold text-gray-900">Drop this month's meter photos here</span>
                    <span class="text-sm text-gray-600">or <span class="font-semibold text-indigo-600 underline">choose photos</span>. One photo per meter, close and straight, with the numbers in good light.</span>
                    <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" multiple :disabled="scanTotal > scanDone" @change="scanFiles($event.target.files); $event.target.value = ''">
                </label>
                <div class="space-y-3 rounded-xl border border-gray-200 p-4 text-sm" aria-live="polite">
                    <template x-if="!scanTotal"><p class="text-gray-600">Readings fill in below, in each meter's row. Readings with a digit that can't be read, or with unusual usage, are marked for you to check. Nothing is saved until you press Save Readings.</p></template>
                    <template x-if="scanTotal">
                        <div class="space-y-2">
                            <div class="flex justify-between gap-2"><strong x-text="scanDone < scanTotal ? 'Reading ' + (scanDone + 1) + ' of ' + scanTotal + ' photos…' : scanTotal + ' photo(s) read'"></strong></div>
                            <div class="h-2 rounded-full bg-indigo-100" role="progressbar" :aria-valuenow="scanDone" aria-valuemin="0" :aria-valuemax="scanTotal" aria-label="Photos read"><div class="h-2 rounded-full bg-indigo-600 transition-all" :style="{ width: (scanDone / scanTotal * 100) + '%' }"></div></div>
                            <p class="flex flex-wrap gap-x-4 gap-y-1">
                                <span class="font-semibold text-emerald-700" x-text="'✓ ' + scanCounts().filled + ' filled in'"></span>
                                <span class="font-semibold text-amber-700" x-show="scanCounts().check" x-text="'! ' + scanCounts().check + ' to check'"></span>
                                <span class="font-semibold text-gray-700" x-show="scanUnmatched.length" x-text="scanUnmatched.length + ' not matched'"></span>
                                <span class="font-semibold text-rose-700" x-show="scanFailed" x-text="scanFailed + ' could not be read'"></span>
                            </p>
                        </div>
                    </template>
                </div>
            </div>
            <template x-for="item in scanUnmatched" :key="item.result.id">
                <div class="flex flex-wrap items-center gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    <img :src="item.result.cutUrl" alt="" class="h-10 w-16 rounded object-cover">
                    <span class="min-w-0 flex-1"><strong x-text="item.name"></strong> <span x-text="item.result.serial ? 'has meter number ' + item.result.serial + ', which matches none of your meters.' : 'shows no meter number that could be read.'"></span> <span x-show="item.result.value" x-text="'Reading ' + item.result.value + '.'"></span></span>
                    <label class="sr-only" :for="'unmatched-' + item.result.id">Meter for this photo</label>
                    <select :id="'unmatched-' + item.result.id" x-model="item.rowId" class="rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Choose meter…</option>
                        <template x-for="row in rows.filter(r => !r.locked)" :key="row.id"><option :value="row.id" x-text="row.location + (row.meter ? ' (' + row.meter + ')' : '')"></option></template>
                    </select>
                    <x-form.secondary-button type="button" x-bind:disabled="!item.rowId" @click="assignUnmatched(item)">Use for this meter</x-form.secondary-button>
                    <x-form.secondary-button type="button" @click="scanUnmatched = scanUnmatched.filter(entry => entry !== item)">Remove</x-form.secondary-button>
                </div>
            </template>
            @if($noNumber->isNotEmpty())
                <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><strong>{{ $noNumber->count() }} meter(s) have no meter number</strong> ({{ $noNumber->take(5)->pluck('location')->implode(', ') }}{{ $noNumber->count() > 5 ? ', …' : '' }}), so their photos can't be matched. Take their photo with Walk Round or the camera button in the row: Smart Scan saves the number it reads when you save the reading.</p>
            @endif
            @foreach($sameNumber as $group)
                <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><strong>{{ $group->pluck('location')->implode(' and ') }}</strong> have the same meter number ({{ $group->first()['meter'] }}), so a photo can't tell them apart. Correct the number under Manage meters.</p>
            @endforeach
        @endif
    </section>
@endif
