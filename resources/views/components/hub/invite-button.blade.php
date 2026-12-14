@props(['user', 'action'])

{{-- "Invite to log in" for tenants and owners while the Anysio hub manages accounts. --}}
@if (\App\Services\Hub\HubMode::enabled())
    @php $canInvite = app(\App\Services\Hub\HubInvitationService::class)->canInvite($user); @endphp
    <x-form.form :action="$action" method="POST" :autofocus="false" class="contents">
        <button type="submit" @disabled(! $canInvite) x-bind:disabled="loading"
            title="{{ $canInvite ? ($user->hub_user_id ? 'Send the sign-in email again' : 'Email this person a link to set their Anysio password') : 'Add a real email address first' }}"
            class="inline-flex items-center px-4 py-2.5 border border-gray-300 shadow-sm text-sm font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 transition-all disabled:cursor-not-allowed disabled:opacity-50">
            <svg class="w-4 h-4 mr-2 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
            </svg>
            {{ $user->hub_user_id ? 'Resend login invite' : 'Invite to log in' }}
        </button>
    </x-form.form>
@endif
