<x-guest-layout>
    @if ($sentTo)
        <div role="status" class="space-y-2 text-sm text-gray-600">
            <h1 class="text-lg font-semibold text-gray-900">Check your email</h1>
            <p>We sent an email to <span class="font-medium text-gray-900">{{ $sentTo }}</span>. Open it to set your password, then log in.</p>
            <p>No email after a few minutes? Check your spam folder, or ask your agent or owner for a new invite link.</p>
        </div>
    @elseif ($user)
        <x-form.form :action="route('invite.accept', $token)" method="POST" class="space-y-4">
            <div class="space-y-1">
                <h1 class="text-lg font-semibold text-gray-900">Hi {{ $user->name }}</h1>
                <p class="text-sm text-gray-600">Enter your email address. We will send you an email to set your password for Anysio.</p>
            </div>
            <div>
                <x-form.input-label for="email" :value="__('Email')" />
                <x-form.text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="email" maxlength="255" />
                <x-form.input-error :messages="$errors->get('email')" class="mt-2" />
            </div>
            <div class="flex justify-end">
                <x-form.primary-button loading="loading">{{ __('Send me the email') }}</x-form.primary-button>
            </div>
        </x-form.form>
    @else
        <div class="space-y-2 text-sm text-gray-600">
            <h1 class="text-lg font-semibold text-gray-900">This link has expired</h1>
            <p>An invite link works once, for {{ \App\Services\AccountInviteLinkService::VALID_DAYS }} days. Ask your agent or owner to send you a new one.</p>
            <p>Already set your password? <a href="{{ route('login') }}" class="text-indigo-600 hover:underline">Log in</a>.</p>
        </div>
    @endif
</x-guest-layout>
