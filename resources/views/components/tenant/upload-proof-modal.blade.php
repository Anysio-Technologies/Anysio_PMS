{{-- Tenant side: one window for the whole My Invoices page. The tenant only picks the receipt; nothing to type. --}}
<div x-data="tenantProofUpload" @open-proof-upload.window="show($event.detail)" @keydown.escape.window="open = false" x-cloak>
    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-[100] flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-labelledby="proof-upload-title">
            <div class="absolute inset-0 bg-slate-900/50" @click="open = false" aria-hidden="true"></div>

            <div class="relative flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-xl sm:max-w-xl sm:rounded-3xl"
                x-show="open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0">

                <div class="flex items-start justify-between gap-3 border-b border-gray-100 bg-gray-50/50 p-5 sm:p-6">
                    <div class="min-w-0">
                        <h3 id="proof-upload-title" class="text-xl font-black text-slate-800">Upload Payment Proof</h3>
                        <p class="mt-1 text-xs font-bold uppercase tracking-widest text-slate-500">
                            Invoice: <span class="text-indigo-600" x-text="invoiceNo"></span> · Balance RM <span x-text="balance"></span>
                        </p>
                    </div>
                    <button type="button" @click="open = false" aria-label="Close"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        <svg aria-hidden="true" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 6l12 12M18 6L6 18" /></svg>
                    </button>
                </div>

                <x-form.form class="flex min-h-0 flex-1 flex-col" x-bind:action="action" method="POST" enctype="multipart/form-data" :autofocus="false"
                    x-on:submit.capture="check($event)">
                    <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-5 sm:p-6">
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Receipt <span class="text-red-600">*</span></p>
                        <input type="file" name="attachment" id="proof-upload-file" class="sr-only" tabindex="-1" aria-label="Receipt file"
                            accept=".jpg,.jpeg,.png,.pdf" data-photo-max-bytes="5242880" @change="changed()">

                        {{-- Phone: take a photo or choose a file. --}}
                        <div class="grid grid-cols-2 gap-3 sm:hidden">
                            <x-form.secondary-button class="min-h-[44px]" @click="pick(true)">Take photo</x-form.secondary-button>
                            <x-form.secondary-button class="min-h-[44px]" @click="pick(false)">Choose file</x-form.secondary-button>
                        </div>
                        {{-- Computer: drop the file or choose it. --}}
                        <div class="hidden items-center gap-4 rounded-xl border-2 border-dashed p-5 sm:flex"
                            :class="dragging ? 'border-indigo-500 bg-indigo-50' : 'border-indigo-200 bg-indigo-50/30'"
                            @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop($event)">
                            <svg aria-hidden="true" class="w-6 h-6 shrink-0 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3" /></svg>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-900">Drop your receipt here, or choose a file</p>
                                <p class="mt-0.5 text-xs text-gray-600">JPG, PNG or PDF, up to 5 MB</p>
                            </div>
                            <x-form.secondary-button class="min-h-[44px] shrink-0" @click="pick(false)">Choose file</x-form.secondary-button>
                        </div>
                        <p class="text-xs text-gray-600 sm:hidden">JPG, PNG or PDF, up to 5 MB</p>

                        <div x-show="file" class="flex items-center gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-3">
                            <svg aria-hidden="true" class="w-5 h-5 shrink-0 text-indigo-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5zm0 0v5h5" /></svg>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-slate-900" x-text="file?.name"></p>
                                <p class="text-xs text-gray-600"><span x-text="file?.size"></span> · ready to send</p>
                            </div>
                            <button type="button" @click="clear()" aria-label="Remove file"
                                class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-indigo-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 6l12 12M18 6L6 18" /></svg>
                            </button>
                        </div>
                        <p x-show="error" x-text="error" role="alert" class="text-sm font-semibold text-red-600"></p>

                        <p class="flex items-start gap-2 text-xs text-gray-600">
                            <svg aria-hidden="true" class="mt-0.5 w-4 h-4 shrink-0 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                            <span>Nothing to type. Your landlord checks the amount and date on the receipt. The invoice stays unpaid until they confirm it.</span>
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-3 border-t border-gray-200 p-4 sm:flex sm:justify-end sm:px-6">
                        <x-form.secondary-button class="min-h-[44px]" @click="open = false">Cancel</x-form.secondary-button>
                        <x-form.primary-button loading="loading" class="min-h-[44px]">Submit receipt</x-form.primary-button>
                    </div>
                </x-form.form>
            </div>
        </div>
    </template>
</div>
