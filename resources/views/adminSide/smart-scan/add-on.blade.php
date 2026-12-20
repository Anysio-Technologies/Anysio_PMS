{{-- Smart Scan add-on: what it does, what it costs, buy it, turn it off. Billing rules: App\Services\SmartScan\SmartScanAddon. --}}
@php
    $rm = fn (int $sen) => 'RM '.number_format($sen / 100, 2);
    $lastDay = fn ($date) => $date?->copy()->subDay()->format('d/m/Y');
    $badge = 'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold uppercase';
@endphp
<x-app-layout>
    <div class="min-h-screen bg-gray-50 py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <x-ui.page-header title="Smart Scan" subtitle="AI reads meter photos and payment proofs so your staff don't have to type." />

            <div class="grid gap-6 lg:grid-cols-5">
                <x-ui.card class="lg:col-span-3">
                    <div class="flex items-center gap-2">
                        <span class="{{ $badge }} border-indigo-200 bg-indigo-50 text-indigo-700">{{ __('Add-on') }}</span>
                        @if($isOn || $givenByAnysio)
                            <span class="{{ $badge }} border-emerald-200 bg-emerald-100 text-emerald-800">{{ $addon?->status === 'cancelling' ? __('Turning off') : __('On') }}</span>
                        @elseif($openInvoice)
                            <span class="{{ $badge }} border-amber-200 bg-amber-100 text-amber-800">{{ __('Waiting for payment') }}</span>
                        @else
                            <span class="{{ $badge }} border-gray-200 bg-gray-100 text-gray-700">{{ __('Locked') }}</span>
                        @endif
                    </div>
                    <ul class="mt-4 space-y-2 text-sm text-gray-700">
                        <li>✓ {{ __('Water meter readings from photos: upload a month of photos, one photo per row, or Walk Round the building.') }}</li>
                        <li>✓ {{ __('Readings that pass the checks save by themselves; the rest are marked Check for a person to confirm.') }}</li>
                        <li>✓ {{ __('Payment proofs fill in the date, method and reference, and check the amount.') }}</li>
                        <li>✓ {{ __('Staff with the Smart Scan permission can use it too.') }}</li>
                    </ul>
                    <p class="mt-4 text-xs text-gray-500">{{ __('Smart Scan can\'t tell when a receipt is fake, so staff still need to check the bank.') }}</p>
                    @if($isOn || $givenByAnysio)
                        <a href="{{ route('admin.utilities.index') }}" class="mt-5 inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-700">{{ __('Open Utilities') }}</a>
                    @endif
                </x-ui.card>

                <x-ui.card class="lg:col-span-2" title="{{ $isOn ? __('Your add-on') : __('Summary') }}">
                    @if($givenByAnysio && !$isOn)
                        <p class="text-sm text-gray-700">{{ __('Anysio has turned Smart Scan on for your account. There is nothing to pay here.') }}</p>
                    @elseif($isOn)
                        <dl class="space-y-3 text-sm">
                            <div class="flex justify-between"><dt class="text-gray-500">{{ __('Price') }}</dt><dd class="font-semibold">{{ $rm($addon->monthly_price) }} / {{ __('month') }}</dd></div>
                            <div class="flex justify-between"><dt class="text-gray-500">{{ __('Paid until') }}</dt><dd class="font-semibold">{{ $lastDay($addon->ends_on) }}</dd></div>
                            <div class="flex justify-between"><dt class="text-gray-500">{{ __('Billed') }}</dt><dd>{{ $addon->with_package ? __('With your package invoice') : __('Its own monthly invoice') }}</dd></div>
                        </dl>
                        @if($canManage)
                            @if($addon->status === 'cancelling')
                                <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{{ __('Smart Scan turns off after :date and won\'t be on your next invoice.', ['date' => $lastDay($addon->ends_on)]) }}</p>
                                <x-form.form method="POST" action="{{ route('smart-scan.add-on.resume') }}" class="mt-4">
                                    <x-form.primary-button loading="loading">{{ __('Keep Smart Scan') }}</x-form.primary-button>
                                </x-form.form>
                            @else
                                <div class="mt-5"><x-form.secondary-button type="button" @click="$dispatch('open-smart-scan-cancel')">{{ __('Turn off Smart Scan') }}</x-form.secondary-button></div>
                                <x-modals.confirmation-modal id="smart-scan-cancel" title="{{ __('Turn off Smart Scan?') }}">
                                    <div class="space-y-4 p-6">
                                        <p class="text-sm text-gray-700">{{ __('Smart Scan stays on until :date, the end of the period you paid for. It won\'t be on your next invoice. Readings, photos and meter numbers are kept. You can add it again any time.', ['date' => $lastDay($addon->ends_on)]) }}</p>
                                        <x-form.form method="POST" action="{{ route('smart-scan.add-on.cancel') }}" class="flex justify-end gap-3">
                                            <x-form.secondary-button type="button" @click="$dispatch('close-smart-scan-cancel')">{{ __('Cancel') }}</x-form.secondary-button>
                                            <x-form.primary-button variant="danger" loading="loading">{{ __('Turn off') }}</x-form.primary-button>
                                        </x-form.form>
                                    </div>
                                </x-modals.confirmation-modal>
                            @endif
                        @endif
                    @elseif($openInvoice)
                        <p class="text-sm text-gray-700">{{ __('Invoice :no for :amount is open. Smart Scan turns on once it is paid and Anysio approves the payment.', ['no' => $openInvoice->invoice_no, 'amount' => $rm((int) $openInvoice->amount_balance)]) }}</p>
                        @if($canManage)
                            {{-- Straight after buying, or from the top bar's "Pay Smart Scan invoice", open the payment window. --}}
                            @if(session('smart_scan_pay') || request()->boolean('pay'))
                                <div x-init="$nextTick(() => $dispatch('open-subscription-payment'))" class="hidden"></div>
                            @endif
                            <button type="button" @click="$dispatch('open-subscription-payment')" class="mt-4 inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-700">{{ __('Pay now') }}</button>
                        @endif
                    @elseif($blocker)
                        <p class="rounded-lg border border-indigo-100 bg-indigo-50 p-3 text-sm font-medium text-indigo-700">{{ $blocker }}</p>
                    @elseif($quote)
                        <x-smart-scan.quote :quote="$quote" :package-name="$management->package?->name" />
                        <x-smart-scan.agree-form class="mt-4 space-y-4">
                            <x-form.primary-button loading="loading">{{ __('Confirm and get invoice') }}</x-form.primary-button>
                        </x-smart-scan.agree-form>
                    @endif
                </x-ui.card>
            </div>
        </div>
    </div>
</x-app-layout>
