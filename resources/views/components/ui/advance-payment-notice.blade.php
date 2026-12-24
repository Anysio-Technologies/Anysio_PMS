{{-- Advance payment sign-in reminder (shown through x-ui.reminders). --}}
@props(['expiresAt', 'invoiceId'])
<div x-data x-init="$store.reminders.set('advance-payment', true, { title: @js(__('Advance payment available')), summary: @js(__('Subscription expires on').' '.$expiresAt->format('d/m/Y')) })"
    data-invoice-id="{{ $invoiceId }}">
    <x-ui.reminder-card id="advance-payment" :kicker="__('Subscription')" :title="__('Advance payment available')">
        <x-slot name="icon">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="m8 16 2.5 2.5L16 13" />
            </svg>
        </x-slot>
        <p>{{ __('Subscription expires on') }} <time datetime="{{ $expiresAt->toDateString() }}" class="font-semibold text-indigo-700">{{ $expiresAt->format('d/m/Y') }}</time>. {{ __('You can make an advance payment before it expires.') }}</p>
        <x-slot name="actions">
            <x-form.primary-button type="button" @click="$dispatch('open-subscription-payment')">{{ __('Make Advance Payment') }}</x-form.primary-button>
        </x-slot>
    </x-ui.reminder-card>
</div>
