@props(['promptOnly' => false, 'notice' => false])
@if($notice)
{{-- Sign-in reminder version: public/pwa/install.js hides the card when the app cannot be installed here. --}}
<div x-data="{ report() { $store.reminders.set('install-app', !this.$refs.card.hidden, { title: @js(__('Install the app')), summary: @js(__('Open Anysio from your home screen')) }) } }"
    x-init="$nextTick(() => report())" @pwa-install-state.window="report()">
    <x-ui.reminder-card id="install-app" :kicker="__('This device')" :title="__('Install the app')" x-ref="card"
        data-pwa-install data-prompt-only="{{ $promptOnly ? 'true' : 'false' }}" hidden>
        <x-slot name="icon">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m-4-4 4 4 4-4M5 16v4a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4" />
            </svg>
        </x-slot>
        <p>Open Anysio from your home screen, like any other app.</p>
        <p data-pwa-instructions>In your browser menu, choose Install app or Add to Home screen. If unavailable, open this page in Chrome on Android or Safari on iPhone.</p>
        <x-slot name="actions">
            <div data-pwa-prompt hidden x-data="{ installing: false }" @pwa-install-state.window="installing = $event.detail.pending">
                <x-form.primary-button type="button" loading="installing" data-pwa-install-button>Install app</x-form.primary-button>
            </div>
        </x-slot>
    </x-ui.reminder-card>
</div>
@else
<x-ui.login-notice title="Install ANYSIO PMS APP" :storage-key="'anysio.install-notice.'.auth()->id()" :dismissible="false"
    data-pwa-install data-prompt-only="{{ $promptOnly ? 'true' : 'false' }}" hidden {{ $attributes }}>
    <x-slot name="icon">
        <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m-4-4 4 4 4-4M5 16v4a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4" />
        </svg>
    </x-slot>
    <div x-data="{ installing: false }" @pwa-install-state.window="installing = $event.detail.pending">
        <p class="text-sm text-gray-600">Open Anysio directly from your home screen.</p>
        <div data-pwa-prompt hidden class="mt-3">
            <x-form.primary-button type="button" loading="installing" data-pwa-install-button>Install app</x-form.primary-button>
        </div>
        <p data-pwa-instructions class="mt-3 text-sm text-gray-600">In your browser menu, choose Install app or Add to Home screen. If unavailable, open this page in Chrome on Android or Safari on iPhone.</p>
    </div>
</x-ui.login-notice>
@endif
