@props(['chart', 'manager', 'day'])

@php
    use App\Services\TrialBalance\ChartOfAccounts;
    $errors = $errors->getBag('accounts');
    $fees = $chart->fees();
@endphp

<x-modal name="trial-balance-accounts" :show="$errors->isNotEmpty()" :shake-on-backdrop="true" maxWidth="2xl">
    <x-form.form method="PUT" action="{{ route('admin.trial-balance.accounts') }}" :autofocus="false" class="flex max-h-[85vh] flex-col">
        <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-6 py-4">
            <div>
                <h2 class="text-lg font-black text-slate-800">Accounts</h2>
                <p class="mt-1 text-sm text-gray-500">Use the account numbers your accountant uses, and choose where each fee goes. A change applies to every day.</p>
            </div>
            <button type="button" @click="$dispatch('close-modal', 'trial-balance-accounts')" class="text-2xl leading-none text-gray-400 hover:text-gray-600" aria-label="Close">&times;</button>
        </div>
        <div class="space-y-6 overflow-y-auto px-6 py-4">
            <input type="hidden" name="date" value="{{ $day->toDateString() }}">
            @can('super-admin')<input type="hidden" name="management_user_id" value="{{ $manager->id }}">@endcan
            <x-form.input-error :messages="collect($errors->all())->unique()->all()" />
            @foreach($chart->accounts()->groupBy('group', true) as $group => $accounts)
                <section>
                    <h3 class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-900">{{ ChartOfAccounts::GROUPS[$group] }}</h3>
                    <div class="space-y-2">
                        @foreach($accounts as $key => $account)
                            <div class="flex items-center gap-3">
                                <div class="w-32 shrink-0">
                                    <x-form.text-input name="numbers[{{ $key }}]" value="{{ old('numbers')[$key] ?? $account['number'] }}" maxlength="20" required autocomplete="off" aria-label="Account number of {{ $account['name'] }}" />
                                </div>
                                <span class="min-w-0 break-words text-sm text-gray-700">{{ $account['name'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
            @if($fees->isNotEmpty())
                <section>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-900">Where each fee goes</h3>
                    <p class="mb-3 mt-1 text-sm text-gray-500">Choose Deposits Held for money you must give back, and Payable to Owners for money you collect and pass to the owner.</p>
                    <div class="space-y-2">
                        @foreach($fees as $fee)
                            @php($id = 'goes-to-'.str_replace(':', '-', $fee['key']))
                            @php($chosen = old('fees')[$fee['key']] ?? $fee['goes_to'])
                            <div class="grid items-center gap-2 sm:grid-cols-2">
                                <label for="{{ $id }}" class="text-sm text-gray-700">{{ $fee['name'] }} <span class="text-xs text-gray-500">({{ $fee['category'] }})</span></label>
                                {{-- A native list: a company can have a hundred fees, too many for the searchable one. --}}
                                <select id="{{ $id }}" name="fees[{{ $fee['key'] }}]" class="h-[38px] w-full rounded-md border-gray-300 py-1.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    @foreach(ChartOfAccounts::DESTINATIONS as $value => $label)
                                        <option value="{{ $value }}" @selected($chosen === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
        <div class="flex justify-end gap-3 border-t border-gray-100 px-6 py-4">
            <x-form.secondary-button @click="$dispatch('close-modal', 'trial-balance-accounts')">Cancel</x-form.secondary-button>
            <x-form.primary-button loading="loading">Save</x-form.primary-button>
        </div>
    </x-form.form>
</x-modal>
