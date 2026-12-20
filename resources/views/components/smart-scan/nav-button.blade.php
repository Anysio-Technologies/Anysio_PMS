@props(['enabled' => null, 'offer' => null])
{{--
    Top bar "Smart Scan" button for management users (account admins and their staff). It opens a pop-up that explains
    what the Smart Scan add-on does inside PMS. Accounts without the add-on see an indigo "Smart Scan" pill (the advert)
    and a way to get it; accounts that have it see a plain icon, and the same pop-up works as a quick guide.
    Hidden for tenants, owners and the platform super admin.
--}}
@php
    $gate = \Illuminate\Support\Facades\Gate::getFacadeRoot();
    $show = $gate->any(['owner-admin', 'is-staff']) && $gate->denies('super-admin');
@endphp
@if($show)
@php
    // What the advert offers: on / buy (BUY NOW + confirmation box) / pay (invoice waiting) / blocked (e.g. staff: ask the account owner).
    $actor = auth()->user();
    $account = get_effective_user();
    $offer ??= ($enabled === null && $actor && $account) ? app(\App\Services\SmartScan\SmartScanAddon::class)->offer($actor, $account) : null;
    $enabled ??= ($offer['state'] ?? null) === 'on';
    $canEnterReadings = $gate->any(['super-admin', 'utilities.enter readings']);
    // Scan frame: four viewfinder corners with a scan line, so it does not look like the What's New sparkle.
    $scanIcon = '<svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V6a2 2 0 0 1 2-2h2"/><path d="M16 4h2a2 2 0 0 1 2 2v2"/><path d="M20 16v2a2 2 0 0 1-2 2h-2"/><path d="M8 20H6a2 2 0 0 1-2-2v-2"/><path d="M8 12h8"/></svg>';
    $tick = '<svg class="mt-0.5 h-4 w-4 shrink-0 text-indigo-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0l-3.5-3.5a1 1 0 1 1 1.4-1.4l2.8 2.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>';
    $groups = [
        ['title' => 'Water meter readings', 'icon' => 'M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316ZM16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z', 'items' => [
            '<b>Upload all of this month\'s photos at once.</b> Each photo is matched to its meter by the meter number, and the reading is filled in.',
            '<b>Or take one photo from a meter\'s row.</b> The reading goes into that row.',
            '<b>Walk Round:</b> walk the building with a phone and take one photo per meter. The next meter opens straight away, and the walking order is kept for next month.',
            'Readings that pass the checks are <b>saved by themselves</b>. Readings that look wrong are marked <b>Check</b> for a person to confirm.',
            '<b>Works with no signal.</b> Photos wait on the phone and are sent when the signal comes back.',
            '<b>Keeps only the digits you record.</b> With the <b>Meter Reading Format</b> setting, a meter showing 1234.902 can be filled in as 234.',
        ]],
        ['title' => 'Payment receipts', 'icon' => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15a2.25 2.25 0 0 1 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z', 'items' => [
            'When you <b>record a payment</b>, it reads the tenant\'s payment proof.',
            'It fills in the <b>date, method and reference number</b>.',
            'It checks that the <b>amount matches the invoice</b> and that the transfer was successful.',
        ]],
    ];
@endphp
{{-- NEW tag: kept in this browser; it goes once the pop-up is opened, or 30 days after the button was first seen. --}}
<div x-data="{
        isNew: false,
        init() {
            try {
                const seen = Number(localStorage.getItem('anysio.smartScan.firstSeen')) || Date.now();
                localStorage.setItem('anysio.smartScan.firstSeen', seen);
                this.isNew = !localStorage.getItem('anysio.smartScan.opened') && Date.now() - seen < 30 * 864e5;
            } catch (e) {}
        },
        open() {
            this.isNew = false;
            try { localStorage.setItem('anysio.smartScan.opened', '1'); } catch (e) {}
            this.$dispatch('open-modal', 'smart-scan-info');
        },
     }" class="flex items-center">
    @if($enabled)
        <button type="button" @click="open()" title="Smart Scan" aria-label="Smart Scan: how it works" aria-haspopup="dialog"
            class="relative inline-flex h-10 w-10 items-center justify-center rounded-md text-indigo-600 transition hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
            {!! $scanIcon !!}
            <span x-show="isNew" x-cloak class="absolute -right-1 top-0 rounded border-2 border-white bg-indigo-600 px-1 text-[9px] font-extrabold uppercase leading-tight tracking-wider text-white" aria-hidden="true">{{ __('New') }}</span>
        </button>
    @else
        <button type="button" @click="open()" title="Smart Scan: let photos fill in your readings" aria-label="Smart Scan add-on: see what it does" aria-haspopup="dialog"
            class="flex items-center gap-1.5 rounded-full border border-indigo-200 bg-white px-2 py-1.5 text-xs font-bold uppercase tracking-wider text-indigo-700 transition hover:bg-indigo-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 sm:px-3">
            {!! $scanIcon !!}
            <span class="hidden lg:inline">{{ __('Smart Scan') }}</span>
            <span x-show="isNew" x-cloak class="rounded bg-indigo-600 px-1.5 py-0.5 text-[10px] font-extrabold uppercase leading-none tracking-wider text-white">{{ __('New') }}</span>
        </button>
    @endif

    <x-modal name="smart-scan-info" :shake-on-backdrop="true" maxWidth="2xl" focusable>
        <div class="flex max-h-[85dvh] flex-col">
            <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-6 py-5">
                <div class="min-w-0 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-xs font-bold uppercase tracking-wider text-indigo-700">{!! str_replace('h-5 w-5', 'h-3.5 w-3.5', $scanIcon) !!} {{ __('Smart Scan') }}</span>
                        <span class="rounded-full border border-gray-200 bg-white px-2.5 py-0.5 text-xs font-bold uppercase text-gray-600">{{ __('Built into Anysio PMS') }}</span>
                        @if($enabled)
                            <span class="rounded-full border border-emerald-200 bg-emerald-100 px-2.5 py-0.5 text-xs font-bold uppercase text-emerald-800">{{ __('On for your account') }}</span>
                        @else
                            <span class="rounded-full border border-gray-200 bg-gray-100 px-2.5 py-0.5 text-xs font-bold uppercase text-gray-800">{{ __('Paid add-on') }}</span>
                        @endif
                    </div>
                    <h2 class="text-lg font-semibold text-slate-900">{{ __('Let photos fill in your readings') }}</h2>
                    <p class="text-sm text-gray-600">{{ __('Smart Scan reads meter photos and payment receipts for you, so your staff don\'t have to type.') }}</p>
                </div>
                <button type="button" @click="$dispatch('close-modal', 'smart-scan-info')" class="rounded-full p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" aria-label="{{ __('Close') }}">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto bg-gray-50 px-6 py-5">
                @foreach($groups as $group)
                    <section class="rounded-xl border border-gray-100 bg-white p-4 shadow-sm">
                        <h3 class="flex items-center gap-2 text-xs font-bold uppercase tracking-widest text-slate-900">
                            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600"><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $group['icon'] }}"/></svg></span>
                            {{ $group['title'] }}
                        </h3>
                        <ul class="mt-3 space-y-2 text-sm text-gray-700">
                            @foreach($group['items'] as $item)
                                <li class="flex gap-2">{!! $tick !!}<span>{!! $item !!}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach

                <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    <b>{{ __('Still check the bank.') }}</b> {{ __('Smart Scan can\'t tell when a receipt is fake, so staff still need to see the money in the bank.') }}
                </p>

                <section class="rounded-xl border border-gray-100 bg-white p-4 shadow-sm">
                    <h3 class="text-xs font-bold uppercase tracking-widest text-slate-900">{{ __('Good to know') }}</h3>
                    <ul class="mt-3 space-y-2 text-sm text-gray-700">
                        <li class="flex gap-2">{!! $tick !!}<span><b>{{ __('Every meter needs its own meter number.') }}</b> {{ __('Photos are matched by that number, so it must be filled in and different for each meter.') }}</span></li>
                        <li class="flex gap-2">{!! $tick !!}<span>{{ __('Smart Scan is turned on for the whole account. Staff can use it too if their role allows it.') }}</span></li>
                        <li class="flex gap-2">{!! $tick !!}<span>{{ __('You keep the final say: every reading and payment can still be changed before it is saved.') }}</span></li>
                    </ul>
                </section>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-100 px-6 py-4">
                @if(!$enabled && ($offer['state'] ?? null) === 'blocked')
                    <x-smart-scan.buy-action :offer="$offer" class="mr-auto" />
                @endif
                <x-form.secondary-button type="button" @click="$dispatch('close-modal', 'smart-scan-info')">{{ __('Close') }}</x-form.secondary-button>
                @if($enabled && $canEnterReadings)
                    <a href="{{ route('admin.utilities.readings') }}" class="inline-flex items-center justify-center rounded-md border border-transparent bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">{{ __('Open Water Reading Entry') }}</a>
                @elseif(!$enabled && in_array($offer['state'] ?? null, ['buy', 'pay'], true))
                    <x-smart-scan.buy-action :offer="$offer" />
                @endif
            </div>
        </div>
    </x-modal>
    {{-- Outside the pop-up: a modal inside another hidden modal can't show. --}}
    @if(!$enabled && $offer)
        <x-smart-scan.buy-modal :offer="$offer" />
    @endif
</div>
@endif
