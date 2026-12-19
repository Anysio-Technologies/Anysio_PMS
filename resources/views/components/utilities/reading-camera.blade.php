{{-- Smart Scan camera button for one meter (needs `row` in scope): on a phone it opens the camera, and the photo fills that meter's reading. --}}
<label x-show="!row.locked" class="relative inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-600 hover:bg-indigo-100 focus-within:ring-2 focus-within:ring-indigo-500"
    :title="'Take a photo of the meter of ' + row.location">
    <span class="sr-only" x-text="'Take a photo of the meter of ' + row.location"></span>
    <svg x-show="!row.scanBusy" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8a2 2 0 0 1 2-2h2l1.5-2h7L17 6h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><circle cx="12" cy="13" r="3.5"/></svg>
    <svg x-show="row.scanBusy" x-cloak class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3"/></svg>
    <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" capture="environment" :disabled="row.scanBusy" @change="scanRow(row, $event.target.files[0]); $event.target.value = ''">
</label>
