@if(session('passkey_setup_offer') && auth()->user()?->hasVerifiedEmail()
    && \Illuminate\Support\Facades\Gate::any(['super-admin', 'settings.manage passkeys'])
    && !request()->routeIs('admin.settings.index') && \Illuminate\Support\Facades\Schema::hasTable('passkey_credentials')
    && !auth()->user()->passkeys()->exists())
<div x-data="passkeySetupPrompt(@js('anysio.passkeys.offer.'.auth()->id()))"
    x-effect="$store.reminders.set('passkey', visible, { title: @js(__('Sign in with a passkey')), summary: @js(__('Use your fingerprint, face or screen lock')) })">
    <x-ui.reminder-card id="passkey" :kicker="__('Security')" :title="__('Sign in with a passkey')">
        <x-slot name="icon">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z" /></svg>
        </x-slot>
        <p>Use your device fingerprint, face, or screen lock. Your biometric data stays with your device.</p>
        <x-slot name="actions">
            <a href="{{ route('admin.settings.index', ['tab' => 'system']) }}#passkeys" @click="dismiss()" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">{{ __('Create passkey') }}</a>
        </x-slot>
    </x-ui.reminder-card>
</div>
@endif
