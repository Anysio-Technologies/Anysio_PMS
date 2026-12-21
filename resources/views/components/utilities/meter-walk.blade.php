{{--
    Smart Scan Walk Round (resources/js/meter-walk.js): choose a building, set the walking order, then one photo per meter
    and straight on to the next. Photos are kept on the phone until read; readings that pass the checks are saved at once.
--}}
@php
    $badge = 'inline-flex shrink-0 items-center rounded-full border px-2 py-0.5 text-xs font-bold uppercase';
    $states = [
        'saved' => ['border-emerald-200 bg-emerald-50 text-emerald-700', 'Saved'],
        'check' => ['border-amber-200 bg-amber-50 text-amber-800', 'Check'],
        'failed' => ['border-rose-200 bg-rose-50 text-rose-700', 'Not read'],
        'waiting' => ['border-indigo-200 bg-indigo-50 text-indigo-700', 'Waiting'],
        'reading' => ['border-indigo-200 bg-indigo-50 text-indigo-700', 'Reading'],
        'saving' => ['border-indigo-200 bg-indigo-50 text-indigo-700', 'Saving'],
        'todo' => ['border-gray-300 bg-white text-gray-600', 'To do'],
    ];
    $camera = '<svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8a2 2 0 0 1 2-2h2l1.5-2h7L17 6h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><circle cx="12" cy="13" r="3.5"/></svg>';
@endphp
<template x-teleport="body">
<div x-show="walkOpen" x-cloak class="fixed inset-0 z-[55] flex flex-col bg-gray-50" role="dialog" aria-modal="true" aria-labelledby="meter-walk-title">
    <header class="flex shrink-0 items-center gap-3 border-b border-gray-200 bg-white px-4 py-3">
        <div class="min-w-0 flex-1">
            <p class="text-xs font-bold uppercase tracking-wider text-indigo-700">Walk Round</p>
            <h2 id="meter-walk-title" class="truncate text-base font-semibold text-gray-900" x-text="walkBuildingLabel || 'Choose a building'"></h2>
        </div>
        <button type="button" class="rounded-full p-2 text-gray-600 hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" aria-label="Close Walk Round" @click="closeWalk()">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </header>

    <div x-show="walkStep !== 'setup'" class="shrink-0 space-y-1 border-b border-gray-200 bg-white px-4 py-2 text-sm" aria-live="polite">
        <p class="flex flex-wrap gap-x-4 gap-y-1">
            <span class="font-semibold text-emerald-700" x-text="'✓ ' + walkCount('saved') + ' saved'"></span>
            <span class="font-semibold text-indigo-700" x-show="walkBusy" x-text="walkBusy + ' being read'"></span>
            <span class="font-semibold text-amber-700" x-show="walkCheckRows.length" x-text="'! ' + walkCheckRows.length + ' to check'"></span>
            <span class="text-gray-600" x-text="walkTodoRows.length + ' to do'"></span>
        </p>
        <p x-show="!walkOnline" class="font-semibold text-amber-800">No signal. Keep going: photos and readings stay on this phone and are sent when the signal is back.</p>
        <p x-show="!walkPhotosKept" class="text-amber-800">This browser can't keep photos if the page closes. Keep this page open until every photo is read.</p>
        <p x-show="walkNotice" class="text-amber-800" x-text="walkNotice"></p>
    </div>

    <main class="min-h-0 flex-1 overflow-y-auto">
        {{-- 1. Building and walking order --}}
        <section x-show="walkStep === 'setup'" class="mx-auto max-w-2xl space-y-5 p-4">
            <div x-show="!walkBuilding" class="space-y-3">
                <h3 class="text-sm font-semibold text-gray-900">Which building are you walking?</h3>
                <template x-for="building in walkBuildings" :key="building.value">
                    <button type="button" class="flex w-full items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 text-left shadow-sm hover:border-indigo-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="chooseWalkBuilding(building.value)">
                        <span class="font-semibold text-gray-900" x-text="building.label"></span>
                        <span class="text-sm text-gray-600" x-text="building.count + ' meter(s)'"></span>
                    </button>
                </template>
                <p x-show="!walkBuildings.length" class="rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-600">No metered water meter is open for readings this month.</p>
            </div>
            <div x-show="walkBuilding" class="space-y-3">
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900">Walking order</h3>
                        <p class="text-sm text-gray-600">Put the meters in the order you walk past them: hold the handle <span aria-hidden="true">⠿</span> and drag a meter up or down, or use the arrows. The order is kept for next month.</p>
                    </div>
                    <button type="button" class="text-sm font-semibold text-indigo-600 underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="chooseWalkBuilding('')">Change building</button>
                </div>
                <ol class="divide-y divide-gray-200 overflow-hidden rounded-xl border border-gray-200 bg-white" :class="walkDragId ? 'select-none' : ''">
                    <template x-for="(row, index) in walkRows" :key="row.id">
                        <li class="relative flex items-center gap-2 px-2 py-2 transition-shadow" :data-walk-meter="row.id"
                            :class="walkDragId === row.id ? 'z-10 bg-indigo-50 shadow-lg ring-2 ring-indigo-500' : 'bg-white'">
                            {{-- Drag handle: only the handle starts a drag, so the list still scrolls with a finger elsewhere. --}}
                            <span class="flex h-10 w-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-gray-400 hover:bg-gray-100 hover:text-gray-600 active:cursor-grabbing"
                                :class="walkDragId === row.id ? 'cursor-grabbing text-indigo-600' : ''" title="Drag to move" aria-hidden="true" @pointerdown="startWalkDrag($event, row.id)">
                                <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20"><circle cx="7" cy="5" r="1.5"/><circle cx="13" cy="5" r="1.5"/><circle cx="7" cy="10" r="1.5"/><circle cx="13" cy="10" r="1.5"/><circle cx="7" cy="15" r="1.5"/><circle cx="13" cy="15" r="1.5"/></svg>
                            </span>
                            <span class="w-6 shrink-0 text-right text-sm font-semibold text-gray-500" x-text="index + 1"></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-gray-900" x-text="row.location"></p>
                                <p class="truncate text-xs text-gray-600" x-text="row.meter ? 'Meter ' + row.meter : 'No meter number yet'"></p>
                            </div>
                            <span x-show="walkStateOf(row) === 'saved'" class="{{ $badge }} {{ $states['saved'][0] }}">Saved</span>
                            <div class="flex shrink-0 gap-1">
                                <button type="button" class="rounded-md border border-gray-300 p-2 text-gray-700 hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:opacity-40" :disabled="index === 0" :aria-label="'Move ' + row.location + ' up'" @click="moveWalkMeter(index, -1)">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 15 7-7 7 7"/></svg>
                                </button>
                                <button type="button" class="rounded-md border border-gray-300 p-2 text-gray-700 hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:opacity-40" :disabled="index === walkRows.length - 1" :aria-label="'Move ' + row.location + ' down'" @click="moveWalkMeter(index, 1)">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                                </button>
                            </div>
                        </li>
                    </template>
                </ol>
            </div>
        </section>

        {{-- 2. One meter at a time --}}
        <section x-show="walkStep === 'walk' && walkCurrent" class="mx-auto flex max-w-md flex-col gap-4 p-4">
            <template x-if="walkCurrent">
                <div class="space-y-4">
                    <p class="text-sm font-semibold text-gray-600" x-text="'Meter ' + (walkIndex + 1) + ' of ' + walkOrder.length"></p>
                    <div class="space-y-2 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="text-2xl font-bold text-gray-900" x-text="walkCurrent.location"></h3>
                            @foreach($states as $state => [$classes, $label])
                                <span x-show="walkStateOf(walkCurrent) === '{{ $state }}' && '{{ $state }}' !== 'todo'" class="{{ $badge }} {{ $classes }}">{{ $label }}</span>
                            @endforeach
                        </div>
                        <p class="text-sm text-gray-600" x-text="walkCurrent.meter ? 'Meter ' + walkCurrent.meter : 'No meter number yet: it is filled in from the photo when the reading is saved.'"></p>
                        <p class="text-sm text-gray-700" x-show="walkCurrent.previous !== '' && walkCurrent.previous !== null">Last reading <strong class="font-mono" x-text="walkCurrent.previous"></strong> <span x-text="'on ' + formatReadingDate(walkCurrent.previousDate)"></span></p>
                        <p class="text-sm font-semibold text-emerald-700" x-show="walkStateOf(walkCurrent) === 'saved'" x-text="'Saved reading ' + walkCurrent.current + '. Take a photo again only to replace it.'"></p>
                    </div>
                    <label class="flex cursor-pointer items-center justify-center gap-3 rounded-2xl bg-indigo-600 px-6 py-6 text-lg font-bold uppercase tracking-widest text-white shadow-lg transition hover:bg-indigo-700 focus-within:ring-2 focus-within:ring-indigo-500 focus-within:ring-offset-2 active:bg-indigo-800">
                        {!! $camera !!} Take Photo
                        <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" capture="environment" @change="walkPhoto($event.target.files[0]); $event.target.value = ''">
                    </label>
                    <p class="text-center text-sm text-gray-600">The next meter opens straight away. The photo is read and saved in the background.</p>
                    <div x-show="walkTyping" class="space-y-2 rounded-xl border border-gray-200 bg-white p-4">
                        <x-form.input-label for="meter-walk-typed" value="Current Reading" />
                        <x-form.text-input id="meter-walk-typed" type="text" inputmode="decimal" enterkeyhint="done" autocomplete="off" x-model="walkTyped" placeholder="For example 1234.567" @keydown.enter.prevent="walkType()" />
                        <x-form.primary-button type="button" class="w-full" @click="walkType()">Save and Next</x-form.primary-button>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <x-form.secondary-button type="button" class="justify-center" x-show="!walkTyping" @click="walkTyping = true; walkTyped = ''; $nextTick(() => document.getElementById('meter-walk-typed')?.focus())">Type Reading</x-form.secondary-button>
                        <x-form.secondary-button type="button" class="justify-center" x-show="walkTyping" @click="walkTyping = false">Use Photo</x-form.secondary-button>
                        <x-form.secondary-button type="button" class="justify-center" @click="walkNext()">Skip</x-form.secondary-button>
                    </div>
                    <button type="button" x-show="walkIndex > 0" class="text-sm font-semibold text-indigo-600 underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" @click="walkBack()">Back to the previous meter</button>
                </div>
            </template>
        </section>

        {{-- 3. Only what needs a look, then save everything --}}
        <section x-show="walkStep === 'review'" class="mx-auto max-w-2xl space-y-5 p-4">
            <p x-show="walkBusy" class="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-sm text-indigo-900" x-text="walkBusy + ' meter(s) are still being read or saved. You can wait here, or close this page: they carry on when you open Walk Round again.'"></p>
            <div class="space-y-2">
                <h3 class="text-sm font-semibold text-gray-900" x-text="'Needs a look (' + walkCheckRows.length + ')'"></h3>
                <p x-show="!walkCheckRows.length" class="rounded-lg border border-gray-200 bg-white p-3 text-sm text-gray-600">Nothing to check.</p>
                <template x-for="row in walkCheckRows" :key="row.id">
                    <div class="flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3">
                        <button type="button" class="shrink-0 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" :aria-label="'Review the photo of ' + row.location" @click="openWalkReview(row.id)">
                            <template x-if="row.scan?.cutUrl"><img :src="row.scan.cutUrl" alt="" class="h-14 w-20 rounded-lg object-cover ring-1 ring-amber-200"></template>
                            <template x-if="!row.scan?.cutUrl"><span class="flex h-14 w-20 items-center justify-center rounded-lg bg-white text-amber-700 ring-1 ring-amber-200">{!! $camera !!}</span></template>
                        </button>
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="font-semibold text-gray-900" x-text="row.location"></p>
                            <p class="text-amber-900" x-text="walkMessage(row) || 'Check this reading.'"></p>
                        </div>
                        <x-form.secondary-button type="button" size="sm" @click="openWalkReview(row.id)">Review</x-form.secondary-button>
                    </div>
                </template>
            </div>
            <div class="space-y-2" x-show="walkTodoRows.length">
                <h3 class="text-sm font-semibold text-gray-900" x-text="'Not done yet (' + walkTodoRows.length + ')'"></h3>
                <template x-for="row in walkTodoRows" :key="row.id">
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-3 text-sm">
                        <span class="min-w-0 truncate font-semibold text-gray-900" x-text="row.location"></span>
                        <x-form.secondary-button type="button" size="sm" @click="walkMeterAt(row.id)">Go to Meter</x-form.secondary-button>
                    </div>
                </template>
            </div>
            <div class="space-y-2" x-show="walkBusyRows.length">
                <h3 class="text-sm font-semibold text-gray-900" x-text="'Being read (' + walkBusyRows.length + ')'"></h3>
                <template x-for="row in walkBusyRows" :key="row.id">
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-indigo-200 bg-white p-3 text-sm">
                        <span class="min-w-0 truncate font-semibold text-gray-900" x-text="row.location"></span>
                        <span class="{{ $badge }} {{ $states['reading'][0] }}" x-text="walkStateOf(row) === 'saving' ? 'Saving' : (walkStateOf(row) === 'reading' ? 'Reading' : 'Waiting')"></span>
                    </div>
                </template>
            </div>
            <div class="space-y-2" x-show="walkSavedRows.length">
                <h3 class="text-sm font-semibold text-gray-900" x-text="'Saved (' + walkSavedRows.length + ')'"></h3>
                <template x-for="row in walkSavedRows" :key="row.id">
                    <div class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white p-3 text-sm">
                        <button type="button" class="shrink-0 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:cursor-default" :disabled="!(row.scan?.cutUrl || row.savedScan?.cutUrl)" :aria-label="'Review the photo of ' + row.location" @click="openWalkReview(row.id)">
                            <template x-if="row.scan?.cutUrl || row.savedScan?.cutUrl"><img :src="row.scan?.cutUrl || row.savedScan?.cutUrl" alt="" class="h-10 w-16 rounded-md object-cover ring-1 ring-gray-200"></template>
                            <template x-if="!(row.scan?.cutUrl || row.savedScan?.cutUrl)"><span class="flex h-10 w-16 items-center justify-center rounded-md bg-gray-50 text-xs text-gray-500 ring-1 ring-gray-200">Typed</span></template>
                        </button>
                        <span class="min-w-0 flex-1 truncate font-semibold text-gray-900" x-text="row.location"></span>
                        <span class="font-mono text-gray-900" x-text="row.current"></span>
                    </div>
                </template>
            </div>
        </section>
    </main>

    <footer class="shrink-0 border-t border-gray-200 bg-white px-4 py-3">
        <div x-show="walkStep === 'setup'" class="mx-auto flex max-w-2xl justify-end">
            <x-form.primary-button type="button" loading="walkOrderSaving" disabled-when="!walkOrder.length" @click="startWalk()">Start Walk</x-form.primary-button>
        </div>
        <div x-show="walkStep === 'walk'" class="mx-auto flex max-w-md items-center gap-3">
            <div class="h-2 flex-1 rounded-full bg-indigo-100" role="progressbar" :aria-valuenow="walkIndex + 1" aria-valuemin="1" :aria-valuemax="walkOrder.length" aria-label="Meters walked"><div class="h-2 rounded-full bg-indigo-600 transition-all" :style="{ width: ((walkIndex + 1) / Math.max(1, walkOrder.length) * 100) + '%' }"></div></div>
            <x-form.secondary-button type="button" @click="walkToReview()"><span x-text="walkCheckRows.length ? 'Review (' + walkCheckRows.length + ')' : 'Review'"></span></x-form.secondary-button>
        </div>
        <div x-show="walkStep === 'review'" class="mx-auto grid max-w-2xl grid-cols-2 gap-3 sm:flex sm:items-center sm:justify-end">
            <x-form.secondary-button type="button" class="justify-center" @click="walkGo(walkIndex)">Back to Walk</x-form.secondary-button>
            <x-form.secondary-button type="button" class="justify-center" @click="walkStep = 'setup'">Change Order</x-form.secondary-button>
            <x-form.primary-button type="button" class="col-span-2" x-show="walkUnsaved.length" @click="walkSaveAll()"><span x-text="'Save All (' + walkUnsaved.length + ')'"></span></x-form.primary-button>
            <x-form.primary-button type="button" class="col-span-2" x-show="!walkUnsaved.length" disabled-when="walkBusy > 0" @click="finishWalk()">Finish</x-form.primary-button>
        </div>
    </footer>

    {{-- Review one meter: the photo large, what was read, and the reading to save. --}}
    <x-modal name="meter-walk-review" :shake-on-backdrop="true" maxWidth="lg">
        <template x-if="walkReviewRow">
            <div class="space-y-4 p-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900" x-text="walkReviewRow.location"></h3>
                        <p class="text-sm text-gray-600" x-text="walkReviewRow.meter ? 'Meter ' + walkReviewRow.meter : 'No meter number yet'"></p>
                    </div>
                    <button type="button" class="rounded-full p-2 text-gray-600 hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" aria-label="Close" @click="cancelWalkReview()">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <template x-if="walkReviewRow.scan?.photoUrl || walkReviewRow.savedScan?.photoUrl">
                    <div class="space-y-2">
                        <button type="button" class="block w-full rounded-lg bg-gray-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" aria-label="Open the full photo" @click="showMeterPhoto(walkReviewRow.scan?.photoUrl || walkReviewRow.savedScan?.photoUrl, walkReviewRow, 'Full photo')">
                            <img :src="walkReviewRow.scan?.photoUrl || walkReviewRow.savedScan?.photoUrl" alt="Water meter photo" class="mx-auto max-h-[40vh] w-full rounded-lg object-contain">
                        </button>
                        <template x-if="walkReviewRow.scan?.cutUrl || walkReviewRow.savedScan?.cutUrl">
                            <img :src="walkReviewRow.scan?.cutUrl || walkReviewRow.savedScan?.cutUrl" alt="Number window cut out of the photo, enlarged" class="w-full rounded-lg ring-1 ring-gray-200">
                        </template>
                    </div>
                </template>
                <p x-show="walkMessage(walkReviewRow)" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" x-text="walkMessage(walkReviewRow)"></p>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-gray-600">Last reading</dt><dd class="font-mono text-gray-900" x-text="walkReviewRow.previous === '' || walkReviewRow.previous === null ? '—' : walkReviewRow.previous"></dd></div>
                    <div x-show="walkReviewRow.scan?.black"><dt class="text-gray-600">Read from photo</dt><dd class="font-mono text-gray-900" x-text="(walkReviewRow.scan?.black || '') + '.' + (walkReviewRow.scan?.red || '')"></dd></div>
                </dl>
                <div class="space-y-1">
                    <x-form.input-label for="meter-walk-review-reading" value="Current Reading" />
                    <x-form.text-input id="meter-walk-review-reading" type="text" inputmode="decimal" autocomplete="off" x-model="walkReviewRow.current" x-bind:disabled="walkReviewRow.locked" placeholder="Type the reading" />
                </div>
                <template x-if="walkReviewRow.scan?.suggestion">
                    <x-form.secondary-button type="button" @click="useSuggestion(walkReviewRow)"><span x-text="'Use ' + walkReviewRow.scan.suggestion + ' (likely from the last reading)'"></span></x-form.secondary-button>
                </template>
                <template x-if="walkReviewRow.scan?.check?.kind === 'wrong' && wrongMeterRow(walkReviewRow)">
                    <x-form.secondary-button type="button" @click="moveScan(walkReviewRow); $dispatch('close-modal', 'meter-walk-review')"><span x-text="'Fill ' + walkReviewRow.scan.wrongMeter.otherLocation + ' instead'"></span></x-form.secondary-button>
                </template>
                <template x-if="walkReviewRow.scan?.check?.kind === 'wrong' && !walkReviewRow.scan.wrongMeter?.otherId">
                    <x-form.secondary-button type="button" @click="keepScan(walkReviewRow)">It is this meter, fill it in</x-form.secondary-button>
                </template>
                <x-form.secondary-button type="button" x-show="hasPhoto(walkReviewRow) && !walkReviewRow.locked" x-bind:disabled="walkReviewRow.scanBusy" @click="walkReviewRemovePhoto()">Remove Photo and Type</x-form.secondary-button>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-4">
                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus-within:ring-2 focus-within:ring-indigo-500">
                        Retake Photo
                        <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" capture="environment" @change="walkPhoto($event.target.files[0], walkReviewRow.id); $event.target.value = ''; $dispatch('close-modal', 'meter-walk-review')">
                    </label>
                    <div class="flex gap-3">
                        <x-form.secondary-button type="button" @click="cancelWalkReview()">Cancel</x-form.secondary-button>
                        <x-form.primary-button type="button" @click="walkReviewSave()">Save Reading</x-form.primary-button>
                    </div>
                </div>
            </div>
        </template>
    </x-modal>
</div>
</template>
