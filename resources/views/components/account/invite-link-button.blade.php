@props(['action', 'user'])

{{-- "Share invite link" for tenants and owners: a one-time link they open to enter their own email. --}}
<x-form.form :action="$action" method="POST" :autofocus="false" class="contents">
    <button type="submit" x-bind:disabled="loading"
        title="Get a link to send this person on WhatsApp. They open it, enter their email and set a password."
        class="inline-flex items-center px-4 py-2.5 border border-gray-300 shadow-sm text-sm font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 transition-all disabled:cursor-not-allowed disabled:opacity-50">
        <svg class="w-4 h-4 mr-2 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
        </svg>
        Share invite link
    </button>
</x-form.form>

@if (session('invite_link'))
    @php
        $invite = session('invite_link');
        $message = "Hi {$invite['name']}, please open this link to set up your Anysio login: {$invite['url']}\nThe link works once and expires on {$invite['expires']}.";
        $whatsapp = 'https://wa.me/'.($invite['whatsapp'] ?? '').'?text='.rawurlencode($message);
    @endphp
    <x-modal name="invite-link" :show="true" :shake-on-backdrop="true" maxWidth="lg" focusable>
        <div class="p-6 space-y-4" x-data="{ copied: false }">
            <div class="flex items-start justify-between gap-4">
                <h2 class="text-lg font-medium text-gray-900">Invite link for {{ $invite['name'] }}</h2>
                <button type="button" @click="$dispatch('close-modal', 'invite-link')" class="text-gray-400 hover:text-gray-600" aria-label="Close">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <p class="text-sm text-gray-600">Send this link only to {{ $invite['name'] }}. They open it, enter their own email, and get an email to set their password.</p>
            <div>
                <x-form.input-label for="invite-link-url" value="Invite link" />
                <x-form.text-input id="invite-link-url" class="mt-1 block w-full text-sm" type="text" :value="$invite['url']" readonly x-ref="url" @focus="$el.select()" />
                <p class="mt-1 text-xs text-gray-500">Works once and expires on {{ $invite['expires'] }}. Making a new link cancels this one.</p>
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <x-form.secondary-button type="button" @click="navigator.clipboard.writeText($refs.url.value).then(() => { copied = true; setTimeout(() => copied = false, 2000) }, () => $refs.url.select())">
                    <span x-text="copied ? 'Copied' : 'Copy link'">Copy link</span>
                </x-form.secondary-button>
                <a href="{{ $whatsapp }}" target="_blank" rel="noopener"
                    class="inline-flex items-center justify-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition">
                    Send on WhatsApp
                </a>
            </div>
            @unless ($invite['whatsapp'])
                <p class="text-xs text-gray-500 text-right">
                    @if (filled($invite['phone'] ?? null))
                        The phone number on this record, {{ $invite['phone'] }}, has no clear country code: WhatsApp will ask you to choose the contact.
                    @else
                        No phone number on this record: WhatsApp will ask you to choose the contact.
                    @endif
                </p>
            @endunless
        </div>
    </x-modal>
@endif
