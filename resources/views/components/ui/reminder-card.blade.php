{{-- One sign-in reminder card. Only one shows at a time; Later and X keep it in the Reminders menu. --}}
@props(['id', 'kicker', 'title'])
<section x-show="$store.reminders.isShown(@js($id))" x-cloak
    x-transition:enter="transition ease-out duration-300 motion-reduce:transition-none" x-transition:enter-start="translate-y-4 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
    aria-labelledby="reminder-{{ $id }}-title"
    {{ $attributes->class('pointer-events-auto rounded-xl border border-indigo-100 bg-white p-4 shadow-2xl') }}>
    <div class="flex items-start gap-3">
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">{{ $icon }}</div>
        <div class="min-w-0 flex-1">
            <p class="text-xs font-bold uppercase tracking-widest text-indigo-600">{{ $kicker }}</p>
            <h2 id="reminder-{{ $id }}-title" class="mt-0.5 text-base font-bold text-slate-900">{{ $title }}</h2>
            <div class="mt-1 space-y-2 text-sm leading-6 text-gray-600">{{ $slot }}</div>
        </div>
        <button type="button" @click="$store.reminders.putOff(@js($id))" aria-label="{{ __('Remind me later') }}" title="{{ __('Remind me later') }}"
            class="-mr-1 -mt-1 rounded-md p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 6 12 12M6 18 18 6" /></svg>
        </button>
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
        <x-form.secondary-button type="button" @click="$store.reminders.putOff('{{ $id }}')">{{ __('Later') }}</x-form.secondary-button>
        {{ $actions ?? '' }}
    </div>
</section>
