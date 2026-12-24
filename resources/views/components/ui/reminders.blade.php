{{-- Sign-in reminders: one card at a time, a few seconds after the page opens. The rest wait in the Reminders menu (x-ui.reminders-menu). --}}
@props(['earlyPaymentAvailable' => false, 'expiresAt' => null, 'invoiceId' => null])
@php
    if (!session()->has('subscription_notice_login')) {
        session()->put('subscription_notice_login', (string) \Illuminate\Support\Str::uuid());
    }
@endphp
<div data-reminders data-login-key="{{ session('subscription_notice_login') }}" data-user-id="{{ auth()->id() }}"
    class="pointer-events-none fixed inset-x-0 bottom-0 z-[60] max-h-dvh overflow-y-auto p-4 sm:left-auto sm:w-[28rem]">
    @if($earlyPaymentAvailable && $expiresAt && $invoiceId)
        <x-ui.advance-payment-notice :expires-at="$expiresAt" :invoice-id="$invoiceId" />
    @endif
    <x-push-notifications :notice="true" />
    <x-pwa-install :promptOnly="true" :notice="true" />
    <x-passkey-setup-prompt />

    <p x-show="$store.reminders.hint" x-cloak role="status"
        class="pointer-events-auto flex items-center gap-3 rounded-lg bg-slate-900 px-4 py-3 text-sm text-white shadow-xl">
        <span>{{ __('Saved in') }} <span class="font-bold uppercase tracking-wider">{{ __('Reminders') }}</span> {{ __('at the top. Open it any time.') }}</span>
    </p>
</div>
