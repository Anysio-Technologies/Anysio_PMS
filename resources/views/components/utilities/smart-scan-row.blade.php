{{-- Smart Scan in one meter's row: the camera button, what was read, and the photo to check it against. --}}
<template x-if="row.scan">
    <div class="mt-2 space-y-2 text-xs">
        <div class="flex flex-wrap items-center gap-2">
            <img :src="row.scan.cutUrl" alt="" class="h-8 w-12 rounded object-cover ring-1 ring-gray-200">
            <span class="font-semibold" :class="{ 'text-emerald-700': row.scan.check.kind === 'ok', 'text-amber-700': ['unclear', 'same'].includes(row.scan.check.kind), 'text-rose-700': ['lower', 'high', 'wrong', 'reused'].includes(row.scan.check.kind), 'text-gray-600': row.scan.check.kind === '' }"
                x-text="row.scan.check.kind === 'ok' || row.scan.check.kind === '' ? '✦ From photo' : (row.scan.check.kind === 'unclear' ? '! Digit unclear' : (row.scan.check.kind === 'wrong' ? '! Wrong meter?' : (row.scan.check.kind === 'reused' ? '! Photo used before' : '! Check usage')))"></span>
            <button type="button" class="font-semibold text-indigo-600 underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="row.scan.open = !row.scan.open" :aria-expanded="row.scan.open" x-text="row.scan.open ? 'Hide photo' : 'Show photo'"></button>
        </div>
        <div x-show="row.scan.open" x-cloak class="space-y-2 rounded-lg border p-2" :class="row.scan.check.kind === 'ok' ? 'border-gray-200 bg-white' : (['unclear', 'same'].includes(row.scan.check.kind) ? 'border-amber-200 bg-amber-50' : 'border-rose-200 bg-rose-50')">
            <p x-show="row.scan.numberNote" class="text-sm text-amber-900" x-text="row.scan.numberNote"></p>
            <p x-show="row.scan.check.message" class="text-sm" :class="['unclear', 'same'].includes(row.scan.check.kind) ? 'text-amber-900' : 'text-rose-800'" x-text="row.scan.check.message"></p>
            <p class="text-gray-700">Read: <span class="font-mono" x-text="row.scan.black + '.' + row.scan.red"></span><span x-show="row.scan.serial" x-text="' · meter ' + row.scan.serial"></span></p>
            <button type="button" class="block rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="showMeterPhoto(row.scan.cutUrl, row, 'Numbers, enlarged')" aria-label="Enlarge the numbers"><img :src="row.scan.cutUrl" alt="Number window cut out of the photo, enlarged" class="w-full max-w-xs rounded"></button>
            <button type="button" class="inline-block font-semibold text-indigo-600 underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="showMeterPhoto(row.scan.photoUrl, row, 'Full photo')">Open full photo</button>
            <template x-if="row.scan.suggestion">
                <div class="space-y-1">
                    <p class="text-amber-900" x-text="'From the previous reading (' + row.previous + '), ' + row.scan.suggestion + ' is likely.'"></p>
                    <x-form.primary-button type="button" size="sm" @click="useSuggestion(row)"><span x-text="'Use ' + row.scan.suggestion"></span></x-form.primary-button>
                </div>
            </template>
            <template x-if="row.scan.check.kind === 'wrong' && wrongMeterRow(row)">
                <x-form.primary-button type="button" size="sm" @click="moveScan(row)"><span x-text="'Fill ' + row.scan.wrongMeter.otherLocation + ' instead'"></span></x-form.primary-button>
            </template>
            <p class="text-rose-800" x-show="row.scan.check.kind === 'wrong' && row.scan.wrongMeter?.otherId && !wrongMeterRow(row)">That meter is not in this list, or its reading is already locked. Change the property filter to fill it.</p>
            <template x-if="row.scan.check.kind === 'wrong' && !row.scan.wrongMeter?.otherId">
                <x-form.secondary-button type="button" @click="keepScan(row)">It is this meter, fill it in</x-form.secondary-button>
            </template>
            <p class="text-gray-600" x-show="row.scan.check.kind !== 'wrong'">Or type the reading in the box above.</p>
        </div>
    </div>
</template>
<template x-if="!row.scan && row.savedScan">
    <button type="button" class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="showMeterPhoto(row.savedScan.photoUrl, row, 'Saved reading ' + row.current)">Meter photo</button>
</template>
