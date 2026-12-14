@props(['section' => 'account', 'title' => 'Anysio account'])

{{-- Shown in place of sign-in settings while the Anysio hub manages accounts (AUTH_DRIVER=hub). --}}
<section {{ $attributes->merge(['class' => 'rounded-lg bg-white p-4 shadow sm:p-8']) }}>
    <h2 class="text-lg font-medium text-gray-900">{{ $title }}</h2>
    <p class="mt-1 text-sm text-gray-600">{{ $slot->isEmpty() ? 'Your name, email, password and passkeys are managed in your Anysio account. Changes there show here automatically.' : $slot }}</p>
    <a href="{{ \App\Services\Hub\HubMode::url($section) }}" target="_blank" rel="noopener"
       class="mt-4 inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
        Open my Anysio account
    </a>
</section>
