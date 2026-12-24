{{-- Reminders button in the top bar: lists every open sign-in reminder (x-ui.reminders) and reopens its card. --}}
<div x-data class="relative" x-show="$store.reminders.count > 0" x-cloak @keydown.escape.window="$store.reminders.menuOpen = false">
    <button type="button" @click="$store.reminders.toggleMenu()" :aria-expanded="$store.reminders.menuOpen" aria-controls="reminders-menu"
        :aria-label="`{{ __('Reminders') }}: ${$store.reminders.count}`"
        :class="$store.reminders.pulse && 'motion-safe:animate-pulse ring-2 ring-indigo-400'"
        class="flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-2 py-1.5 text-xs font-bold uppercase tracking-wider text-indigo-700 transition hover:bg-indigo-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 sm:px-3">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
        <span class="hidden sm:inline">{{ __('Reminders') }}</span>
        <span x-text="$store.reminders.count" class="flex h-5 min-w-5 items-center justify-center rounded-full bg-indigo-600 px-1 text-[11px] text-white"></span>
    </button>

    <div id="reminders-menu" x-show="$store.reminders.menuOpen" x-cloak @click.outside="$store.reminders.menuOpen = false"
        class="fixed inset-x-4 top-16 z-50 overflow-hidden rounded-xl border border-gray-100 bg-white shadow-2xl sm:absolute sm:inset-x-auto sm:right-0 sm:top-auto sm:mt-3 sm:w-96">
        <div class="border-b bg-gray-50 px-4 py-3">
            <span class="text-xs font-bold uppercase tracking-widest text-gray-500">{{ __('Reminders') }}</span>
        </div>
        <ul>
            <template x-for="item in $store.reminders.list" :key="item.id">
                <li class="flex items-center gap-3 border-b border-gray-50 px-4 py-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-slate-900" x-text="item.title"></p>
                        <p class="mt-0.5 text-xs text-gray-500" x-text="item.summary"></p>
                    </div>
                    <button type="button" @click="$store.reminders.open(item.id)"
                        class="shrink-0 rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-bold uppercase tracking-wider text-white hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">{{ __('Open') }}</button>
                </li>
            </template>
        </ul>
    </div>
</div>
