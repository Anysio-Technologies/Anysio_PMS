{{-- Smart Scan for the meter open in the check panel: what was read, the photo to check it against, and the fixes on offer. --}}
<template x-if="row.scan">
    <div class="space-y-2 text-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Photo</p>
        <p x-show="row.scan.numberNote" class="rounded-lg border border-amber-200 bg-amber-50 p-2 text-amber-900" x-text="row.scan.numberNote"></p>
        <button type="button" class="block w-full rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="showMeterPhoto(row.scan.cutUrl, row, 'Numbers, enlarged')" aria-label="Enlarge the numbers"><img :src="row.scan.cutUrl" alt="Number window cut out of the photo, enlarged" class="w-full rounded-lg ring-1 ring-gray-200"></button>
        <p class="text-gray-700">Read: <span class="font-mono" x-text="row.scan.black + '.' + row.scan.red"></span><span x-show="row.scan.serial" x-text="' · meter ' + row.scan.serial"></span>
            · <button type="button" class="font-medium text-indigo-600 hover:text-indigo-900 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="showMeterPhoto(row.scan.photoUrl, row, 'Full photo')">Open full photo</button></p>
        <template x-if="row.scan.suggestion">
            <div class="space-y-1">
                <p class="text-amber-900" x-text="'From the previous reading (' + row.previous + '), ' + row.scan.suggestion + ' is likely.'"></p>
                <x-form.primary-button type="button" size="sm" @click="useSuggestion(row)"><span x-text="'Use ' + row.scan.suggestion"></span></x-form.primary-button>
            </div>
        </template>
        <template x-if="row.scan.check.kind === 'wrong' && wrongMeterRow(row)">
            <x-form.primary-button type="button" size="sm" @click="const other = wrongMeterRow(row); moveScan(row); openCheck(other)"><span x-text="'Fill ' + row.scan.wrongMeter.otherLocation + ' instead'"></span></x-form.primary-button>
        </template>
        <p class="text-rose-800" x-show="row.scan.check.kind === 'wrong' && row.scan.wrongMeter?.otherId && !wrongMeterRow(row)">That meter is not in this list, or its reading is already locked. Change the property filter to fill it.</p>
        <template x-if="row.scan.check.kind === 'wrong' && !row.scan.wrongMeter?.otherId">
            <x-form.secondary-button type="button" @click="keepScan(row)">It is this meter, fill it in</x-form.secondary-button>
        </template>
    </div>
</template>
<template x-if="!row.scan && row.savedScan">
    <button type="button" class="inline-flex items-center gap-1 text-sm font-medium text-indigo-600 hover:text-indigo-900 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="showMeterPhoto(row.savedScan.photoUrl, row, 'Saved reading ' + row.current)">Meter photo</button>
</template>
<div x-show="hasPhoto(row) && !row.locked" class="space-y-1">
    <p x-show="!row.scan && !row.savedScan" class="text-sm text-gray-700">This reading has a photo.</p>
    <x-form.secondary-button type="button" x-bind:disabled="row.scanBusy" @click="const panel = $el.closest('aside'); if (await removePhoto(row)) panel?.querySelector('input[type=number]')?.focus()">Remove Photo and Type</x-form.secondary-button>
</div>
