{{-- "Send login invite now": invites the people being added to their Anysio login. Only shown when PMS signs in through the hub. --}}
@props(['hint' => 'Tick only when the email is really theirs. They will get an email to set their Anysio password.'])
@if (\App\Services\Hub\HubMode::enabled())
    <label {{ $attributes->merge(['class' => 'flex items-start gap-2 cursor-pointer']) }}>
        <x-form.checkbox name="send_login_invite" value="1" class="mt-0.5" :checked="(bool) old('send_login_invite')" />
        <span>
            <span class="block text-xs font-semibold uppercase tracking-wider text-gray-700">Send login invite now</span>
            <span class="block text-xs text-gray-500">{{ $hint }}</span>
        </span>
    </label>
@endif
