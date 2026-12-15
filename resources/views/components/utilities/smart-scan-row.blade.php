{{-- Smart Scan in one meter's row: the camera button, what was read, and the photo to check it against. --}}
<template x-if="row.scan">
    <div class="mt-2 space-y-2 text-xs">
        <div class="flex flex-wrap items-center gap-2">
            <img :src="row.scan.cutUrl" alt="" class="h-8 w-12 rounded object-cover ring-1 ring-gray-200">
            <span class="font-semibold" :class="{ 'text-emerald-700': row.scan.check.kind === 'ok', 'text-amber-700': row.scan.check.kind === 'unclear', 'text-rose-700': ['lower', 'high', 'wrong'].includes(row.scan.check.kind), 'text-gray-600': row.scan.check.kind === '' }"
                x-text="row.scan.check.kind === 'ok' || row.scan.check.kind === '' ? '✦ From photo' : (row.scan.check.kind === 'unclear' ? '! Digit unclear' : (row.scan.check.kind === 'wrong' ? '! Wrong meter?' : '! Check usage'))"></span>
            <button type="button" class="font-semibold text-indigo-600 underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="row.scan.open = !row.scan.open" :aria-expanded="row.scan.open" x-text="row.scan.open ? 'Hide photo' : 'Show photo'"></button>
        </div>
        <div x-show="row.scan.open" x-cloak class="space-y-2 rounded-lg border p-2" :class="row.scan.check.kind === 'ok' ? 'border-gray-200 bg-white' : (row.scan.check.kind === 'unclear' ? 'border-amber-200 bg-amber-50' : 'border-rose-200 bg-rose-50')">
            <p x-show="row.scan.check.message" class="text-sm" :class="row.scan.check.kind === 'unclear' ? 'text-amber-900' : 'text-rose-800'" x-text="row.scan.check.message"></p>
            <p class="text-gray-700">Read: <span class="font-mono" x-text="row.scan.black + '.' + row.scan.red"></span><span x-show="row.scan.serial" x-text="' · meter ' + row.scan.serial"></span></p>
            <a :href="row.scan.cutUrl" target="_blank" rel="noopener" class="block"><img :src="row.scan.cutUrl" alt="Number window cut out of the photo, enlarged" class="w-full max-w-xs rounded"></a>
            <a :href="row.scan.photoUrl" target="_blank" rel="noopener" class="inline-block font-semibold text-indigo-600 underline underline-offset-2">Open full photo</a>
            <template x-if="row.scan.suggestion">
                <div class="space-y-1">
                    <p class="text-amber-900" x-text="'From the previous reading (' + row.previous + '), ' + row.scan.suggestion + ' is likely.'"></p>
                    <x-form.primary-button type="button" size="sm" @click="useSuggestion(row)"><span x-text="'Use ' + row.scan.suggestion"></span></x-form.primary-button>
                </div>
            </template>
            <p class="text-gray-600" x-show="row.scan.check.kind !== 'wrong'">Or type the reading in the box above.</p>
        </div>
    </div>
</template>
<template x-if="!row.scan && row.savedScan">
    <a :href="row.savedScan.photoUrl" target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 underline underline-offset-2">Meter photo</a>
</template>
