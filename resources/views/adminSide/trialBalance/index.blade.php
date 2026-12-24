@php
    use App\Services\TrialBalance\ChartOfAccounts;
    use App\Support\Money;
    $amount = fn (int $cents) => $cents ? Money::amount($cents) : '-';
    $accountQuery = Gate::allows('super-admin') && $manager ? ['management_user_id' => $manager->id] : [];
    $dayUrl = fn ($date) => route('admin.trial-balance.index', array_filter($accountQuery + ['date' => $date->toDateString(), 'property_id' => ($property ?? null)?->id]));
@endphp

<x-app-layout>
    <style>
        @media print {
            @page { size: A4 landscape; margin: 10mm; }
            body nav, .no-print { display: none !important; }
            .print-area { padding: 0 !important; background: #fff !important; }
            .print-area * { box-shadow: none !important; }
            .print-area td, .print-area tbody th { padding-top: 4px !important; padding-bottom: 4px !important; }
            .print-area tfoot { display: table-row-group; } /* the total once, not on every sheet */
            .print-area tr, .print-area li { break-inside: avoid; }
        }
    </style>
    <div class="print-area min-h-screen bg-gray-50 py-12 font-sans">
        <div class="mx-auto max-w-page space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-3">
                        <h1 class="text-3xl font-bold tracking-tight text-slate-900">Trial Balance</h1>
                        @isset($report)
                            @if($report['balanced'] && !$report['difference'])<x-ui.badge status="Balanced" class="!border-emerald-200 !bg-emerald-100 !text-emerald-800" />
                            @else<x-ui.badge status="To check" class="!border-rose-200 !bg-rose-100 !text-rose-800" />@endif
                        @endisset
                    </div>
                    <p class="mt-2 text-sm text-gray-500">{{ $manager ? $manager->name.', '.$day->format('d/m/Y').', '.($property ? $property->name : 'all properties') : 'Check the money of one day, account by account.' }}</p>
                </div>
                @isset($report)
                    <div class="no-print flex flex-wrap gap-2">
                        @if($canManageAccounts)<x-form.secondary-button x-data @click="$dispatch('open-modal', 'trial-balance-accounts')">Accounts</x-form.secondary-button>@endif
                        @if($canPrint)<x-form.primary-button type="button" x-data @click="window.print()">Print</x-form.primary-button>@endif
                    </div>
                @endisset
            </div>

            <div class="no-print rounded-xl border border-gray-100 bg-white p-5 shadow-lg">
                <x-form.form method="GET" action="{{ route('admin.trial-balance.index') }}" :autofocus="false" class="flex flex-wrap items-end gap-4">
                    @can('super-admin')
                        <div class="w-full sm:w-64">
                            <x-form.input-label for="trial-balance-manager" value="Management account" class="mb-1" />
                            <x-form.input-select id="trial-balance-manager" name="management_user_id" :options="$managers" valueField="id" labelField="name" :value="$manager?->id" placeholder="Select an account" />
                        </div>
                    @endcan
                    <div class="w-full sm:w-48">
                        <x-form.input-label for="trial-balance-date" value="Date" class="mb-1" />
                        <x-form.date-input id="trial-balance-date" name="date" :value="$day->toDateString()" :maxDate="today()->toDateString()" />
                    </div>
                    @if($manager)
                        <div class="w-full sm:w-64">
                            <x-form.input-label for="trial-balance-property" value="Property" class="mb-1" />
                            <x-form.input-select id="trial-balance-property" name="property_id" :options="collect(['' => 'All properties'])->union($properties)" :value="$property?->id" placeholder="All properties" />
                        </div>
                    @endif
                    <x-form.primary-button loading="loading">Show</x-form.primary-button>
                    @if($manager)
                        <div class="flex gap-2 sm:ml-auto">
                            <x-form.secondary-button :href="$dayUrl($day->copy()->subDay())">Previous Day</x-form.secondary-button>
                            @if($day->lt(today()))<x-form.secondary-button :href="$dayUrl($day->copy()->addDay())">Next Day</x-form.secondary-button>@endif
                        </div>
                    @endif
                </x-form.form>
                <x-form.input-error :messages="array_merge($errors->get('date'), $errors->get('property_id'))" class="mt-2" />
            </div>

            @if(!$manager)
                <x-ui.card><p class="text-sm text-gray-500">Choose a management account to see its Trial Balance.</p></x-ui.card>
            @else
                @php($summary = $report['summary'])
                <section class="grid grid-cols-2 gap-4 rounded-xl border border-gray-100 bg-white p-5 shadow-lg md:grid-cols-3 xl:grid-cols-6" aria-label="Summary of the day">
                    @foreach([
                        ['Cash Received', $summary['cash_in'], null],
                        ['Bank Received', $summary['bank_in'], null],
                        ['Invoices Raised', $summary['raised'], $summary['raised_count'].' '.Str::plural('invoice', $summary['raised_count'])],
                        ['Invoices Voided', $summary['voided'], $summary['voided_count'].' '.Str::plural('invoice', $summary['voided_count'])],
                        ['Refunds Paid', $summary['paid_out'], null],
                        ['Still to Collect', $summary['to_collect'], 'up to the end of this day'],
                    ] as [$label, $cents, $note])
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $label }}</p>
                            <p class="mt-1 break-words text-xl font-bold tabular-nums text-slate-900">{{ Money::rm($cents) }}</p>
                            @if($note)<p class="text-xs text-gray-500">{{ $note }}</p>@endif
                        </div>
                    @endforeach
                </section>

                @if($report['difference'])
                    <div class="rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                        <p class="font-semibold">{{ Money::rm(abs($report['difference'])) }} could not be matched to an account.</p>
                        <p class="mt-1">Some records do not fit together, for example an invoice whose items do not add up to its total. Open "Difference to Check" on the day it appears to find them.</p>
                    </div>
                @endif

                <section class="rounded-xl border border-gray-100 bg-white shadow-lg" x-data="{
                        movement: true, open: null, html: {}, loading: null,
                        toggle(key) {
                            if (this.open === key) { this.open = null; return; }
                            this.open = key;
                            if (!this.html[key]) this.load(key, 1);
                        },
                        async load(key, page) {
                            this.loading = key;
                            try {
                                const url = new URL(@js(route('admin.trial-balance.entries', array_filter($accountQuery + ['date' => $day->toDateString(), 'property_id' => $property?->id]))));
                                url.searchParams.set('account', key);
                                url.searchParams.set('page', page);
                                const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json, text/html' } });
                                if (!response.ok) throw new Error((await response.json().catch(() => ({}))).message || 'The transactions could not be loaded. Try again.');
                                this.html[key] = await response.text();
                            } catch (error) {
                                if (!this.html[key] && this.open === key) this.open = null;
                                window.showErrorModal(error.message, 'Trial Balance');
                            } finally {
                                if (this.loading === key) this.loading = null;
                            }
                        },
                    }">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 p-5">
                        <div>
                            <h2 class="text-xl font-semibold text-slate-800">Accounts</h2>
                            <p class="no-print mt-1 text-sm text-gray-500">Click an account to see the transactions behind it.</p>
                        </div>
                        <div class="no-print inline-flex overflow-hidden rounded-md border border-gray-300" role="group" aria-label="Columns to show">
                            <button type="button" @click="movement = true" :aria-pressed="movement" class="px-3 py-2 text-xs font-semibold uppercase tracking-widest" :class="movement ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50'">Daily Movement</button>
                            <button type="button" @click="movement = false; open = null" :aria-pressed="!movement" class="px-3 py-2 text-xs font-semibold uppercase tracking-widest" :class="movement ? 'bg-white text-gray-700 hover:bg-gray-50' : 'bg-indigo-600 text-white'">Balance Only</button>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[820px] text-left text-sm" data-trial-balance>
                            <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500">
                                <tr>
                                    <th scope="col" class="px-6 py-3">Account No.</th>
                                    <th scope="col" class="px-6 py-3">Account</th>
                                    <th scope="col" class="px-6 py-3 text-right" x-show="movement">Opening</th>
                                    <th scope="col" class="px-6 py-3 text-right"><span x-text="movement ? 'Debit' : 'Balance Debit'">Debit</span></th>
                                    <th scope="col" class="px-6 py-3 text-right"><span x-text="movement ? 'Credit' : 'Balance Credit'">Credit</span></th>
                                    <th scope="col" class="px-6 py-3 text-right" x-show="movement">Closing</th>
                                </tr>
                            </thead>
                            @foreach($report['groups'] as $group => $accounts)
                                <tbody class="divide-y divide-gray-100">
                                    <tr class="bg-indigo-50"><th scope="colgroup" colspan="6" class="px-6 py-2 text-xs font-bold uppercase tracking-wider text-indigo-700">{{ ChartOfAccounts::GROUPS[$group] }}</th></tr>
                                    @foreach($accounts as $key => $account)
                                        <tr class="transition-colors duration-150 hover:bg-indigo-50" data-account="{{ $key }}">
                                            <td class="whitespace-nowrap px-6 py-3 text-gray-500">{{ $account['number'] }}</td>
                                            <td class="px-6 py-3">
                                                <button type="button" x-show="movement" @click="toggle(@js($key))" :aria-expanded="open === @js($key)" class="text-left font-semibold text-indigo-600 transition-colors hover:text-indigo-900">{{ $account['name'] }}</button>
                                                <span x-show="!movement" x-cloak class="font-semibold text-slate-900">{{ $account['name'] }}</span>
                                            </td>
                                            <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums" x-show="movement">{{ $amount($account['opening']) }}</td>
                                            <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums"><span x-show="movement">{{ $amount($account['debit']) }}</span><span x-show="!movement" x-cloak>{{ $amount(max(0, $account['closing'])) }}</span></td>
                                            <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums"><span x-show="movement">{{ $amount($account['credit']) }}</span><span x-show="!movement" x-cloak>{{ $amount(max(0, -$account['closing'])) }}</span></td>
                                            <td class="whitespace-nowrap px-6 py-3 text-right font-semibold tabular-nums text-slate-900" x-show="movement">{{ $amount($account['closing']) }}</td>
                                        </tr>
                                        <tr x-show="movement && open === @js($key)" x-cloak class="bg-gray-50">
                                            <td colspan="6" class="p-0">
                                                <p x-show="loading === @js($key)" class="px-6 py-3 text-sm text-gray-500">Loading...</p>
                                                <div x-html="html[@js($key)] || ''" @click="const button = $event.target.closest('[data-page]'); if (button) load(@js($key), button.dataset.page)"></div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                            @php($totals = $report['totals'])
                            <tfoot class="border-t-2 border-gray-300 bg-gray-50 font-bold text-slate-900">
                                <tr>
                                    <td class="px-6 py-3" colspan="2">TOTAL</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums" x-show="movement">{{ Money::amount($totals['opening']) }}</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums"><span x-show="movement">{{ Money::amount($totals['debit']) }}</span><span x-show="!movement" x-cloak>{{ Money::amount($totals['closing_debit']) }}</span></td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums"><span x-show="movement">{{ Money::amount($totals['credit']) }}</span><span x-show="!movement" x-cloak>{{ Money::amount($totals['closing_credit']) }}</span></td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums" x-show="movement">{{ Money::amount($totals['closing_debit'] - $totals['closing_credit']) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <p class="border-t border-gray-100 px-6 py-3 text-xs text-gray-500">An amount in brackets is a credit balance. Total debit must equal total credit, and the opening and closing totals must be 0.00. The Cash and Bank balances only count money recorded in this system. Expenses and the balance from before you started using the system are not included, so they are not your bank statement balance.</p>
                </section>

                <div class="grid items-start gap-6 lg:grid-cols-2">
                    <x-ui.card title="To Check Before Closing the Day" subtitle="A balanced page can still hide these mistakes."><x-trial-balance.checks :checks="$checks" /></x-ui.card>
                    <x-ui.card title="Compare With Real Money" subtitle="Type the money really received on this day. The system shows the difference.">
                        @if($property)
                            <p class="text-sm text-gray-500">Choose all properties to compare the money and mark the day as checked.</p>
                        @else
                            <x-trial-balance.sign-off :manager="$manager" :day="$day" :report="$report" :check="$check" :changed="$changedAfterCheck" :fingerprint="$fingerprint" :can-check="$canCheck" />
                        @endif
                    </x-ui.card>
                </div>

                @if($canManageAccounts)<x-trial-balance.accounts-modal :chart="$report['chart']" :manager="$manager" :day="$day" />@endif
            @endif
        </div>
    </div>
</x-app-layout>
