@props(['notice' => false])
@php
    $pushOptions = app(\App\Services\WebPushService::class)->browserOptions();
@endphp
<div x-data="pushNotifications(@js($pushOptions))"
    @if($notice)
        x-effect="$store.reminders.set('notifications', showNotice, { title: @js(__('Turn on alerts')), summary: @js(__('Get an alert on this device for new notifications')) })"
    @else
        x-show="enabled" x-cloak
    @endif
    @anysio-push-preference.window="preferenceChanged($event.detail)"
    @pageshow.window="if ($event.persisted) { busy = false; init(); }">
@if($notice)
    <x-ui.reminder-card id="notifications" :kicker="__('This device')" :title="__('Turn on alerts')">
        <x-slot name="icon">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" /></svg>
        </x-slot>
        <p>Get an alert on this device when you receive an Anysio notification. Ticket alerts show the subject and a short message preview.</p>
        <p x-show="permission === 'denied'" class="rounded-lg bg-indigo-50 px-3 py-2.5">Notifications are blocked. Open this site's browser settings, allow notifications, then reload this page.</p>
        <p x-show="error" x-text="error" role="alert" class="text-red-600"></p>
        <x-slot name="actions">
            <x-form.primary-button type="button" loading="busy" x-show="permission !== 'denied'" @click="enable()">Turn on alerts</x-form.primary-button>
        </x-slot>
    </x-ui.reminder-card>
@else
<section class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
    <div class="max-w-xl">
        <h2 class="text-lg font-medium text-gray-900">Device notifications</h2>
        <p class="mt-1 text-sm text-gray-600">Get alerts on this phone or computer when you receive an Anysio notification. Enable this separately on each device.</p>
        <p class="mt-2 text-sm text-gray-600" role="status" x-text="status"></p>
        <p class="mt-2 text-sm text-red-600" role="alert" x-text="error" x-show="error" x-cloak></p>
        <div class="mt-4 flex flex-wrap gap-3" x-show="supported && options.configured" x-cloak>
            <x-form.secondary-button type="button" loading="busy" x-show="enabled" @click="disable()">Disable notifications</x-form.secondary-button>
            <x-form.secondary-button type="button" loading="busy" x-show="enabled" @click="test()">Send test notification</x-form.secondary-button>
        </div>
        <p class="mt-3 text-sm text-gray-500">Notifications continue after you sign out. Signing in to another account switches this device to that account. Ticket alerts include the subject and a short message preview, including when signed out. Device settings and Do Not Disturb control banners and sounds.</p>
    </div>
</section>
@endif
</div>
