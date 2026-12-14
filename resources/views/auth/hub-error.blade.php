<x-guest-layout>
    <h1 class="text-xl font-bold text-slate-900">We could not sign you in</h1>
    <p class="mt-2 text-sm text-gray-600">{{ $message }}</p>

    <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ $logoutUrl }}" class="text-sm text-gray-600 underline hover:text-gray-900">Use a different Anysio account</a>
        @if ($actionUrl)
            <a href="{{ $actionUrl }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-700">{{ $actionLabel }}</a>
        @else
            <a href="{{ route('hub.redirect') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-700">Try again</a>
        @endif
    </div>
</x-guest-layout>
