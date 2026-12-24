{{--
    Shared error modal. Included once in layouts/app.blade.php.
    Show any front-end error with:  window.showErrorModal('What went wrong and what to do.', 'Optional title')
    Never use alert() for errors.
--}}
{{-- x-data starts Alpine here: the layout has none around this, and without it the popup never opens. --}}
<div x-data>
<x-modals.confirmation-modal id="app-error" title="Something went wrong" maxWidth="sm:max-w-md" zIndex="z-[10100]">
    <div x-data="{ heading: '', message: '' }"
         @open-app-error.window="heading = $event.detail?.title || ''; message = $event.detail?.message || 'Please try again.'"
         class="p-6"
         role="alertdialog"
         aria-live="assertive">
        <div class="flex items-start gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-rose-50 text-rose-600">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zM21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <div class="min-w-0">
                <p x-show="heading" x-text="heading" class="text-sm font-bold text-slate-800"></p>
                <p x-text="message" class="whitespace-pre-line break-words text-sm text-gray-700"></p>
            </div>
        </div>
        <div class="mt-6 flex justify-end">
            <x-form.primary-button type="button" @click="$dispatch('close-app-error')">OK</x-form.primary-button>
        </div>
    </div>
</x-modals.confirmation-modal>
</div>

@once
    <script>
        window.showErrorModal = function (message, title = '') {
            window.dispatchEvent(new CustomEvent('open-app-error', {
                detail: { message: String(message || ''), title: String(title || '') },
            }));
        };
    </script>
@endonce
