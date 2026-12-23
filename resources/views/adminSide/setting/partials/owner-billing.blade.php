@php
    $ownerBillingKey = \App\Services\OwnerBillingService::SETTING_KEY;
    $ownerBillingTargets = ['property' => 'Property', 'unit' => 'Unit', 'room' => 'Room'];
    $ownerBillingDays = collect(range(1, 28))->mapWithKeys(fn ($day) => [$day => __('Day').' '.$day])->all()
        + [\App\Services\OwnerBillingService::LAST_DAY => __('Last day')];
    $ownerBillingMonths = ['current' => __('Same month'), 'next' => __('Next month')];
    $ownerBillingModes = array_map('__', \App\Services\OwnerBillingService::MODES);
    $ownerBillingLinks = array_map('__', \App\Services\OwnerBillingService::LINKS);
    $ownerBillingProperties = $ownerBillingProperties ?? [];
    // Stored amounts are cents; the form edits RM.
    $ownerBillingRules = old($ownerBillingKey.'.rules', collect(data_get($settings, $ownerBillingKey.'.value.rules', []))
        ->map(fn ($rule) => [
            'mode' => $rule['mode'] ?? null,
            'link_with' => $rule['link_with'] ?? null,
            'targets' => $rule['targets'] ?? [],
            'fee_type_id' => $rule['fee_type_id'] ?? '',
            'amount' => number_format(((int) ($rule['amount'] ?? 0)) / 100, 2, '.', ''),
            'property_prices' => collect($rule['property_prices'] ?? [])->only(array_keys($ownerBillingProperties))
                ->map(fn ($cents, $id) => ['property_id' => $id, 'amount' => number_format($cents / 100, 2, '.', '')])->values()->all(),
            'billing_day' => $rule['billing_day'] ?? 1,
            'bill_for' => $rule['bill_for'] ?? 'current',
        ])->all()) ?: [];
    // Alpine rows: the shared select binds arrays, so single choices are one-item arrays.
    $ownerBillingRows = collect($ownerBillingRules)->values()->map(fn ($rule, $i) => [
        'uid' => $i + 1,
        'mode' => [(string) ($rule['mode'] ?? \App\Services\OwnerBillingService::MODE_AUTO)],
        'link' => [(string) ($rule['link_with'] ?? array_key_first($ownerBillingLinks))],
        'targets' => array_values((array) ($rule['targets'] ?? [])),
        'fee' => filled($rule['fee_type_id'] ?? null) ? [(string) $rule['fee_type_id']] : [],
        'amount' => $rule['amount'] ?? '',
        // Properties with the same price share one row.
        'prices' => collect(is_array($rule['property_prices'] ?? null) ? $rule['property_prices'] : [])
            ->groupBy(fn ($price) => (string) ($price['amount'] ?? ''))->values()->map(fn ($group, $j) => [
                'uid' => $j + 1,
                'properties' => $group->pluck('property_id')->filter()->map(fn ($id) => (string) $id)->unique()->values()->all(),
                'amount' => $group->first()['amount'] ?? '',
            ])->all(),
        'day' => [(string) ($rule['billing_day'] ?? 1)],
        'billFor' => [(string) ($rule['bill_for'] ?? 'current')],
    ])->all();
    $ownerBillingActive = filter_var(old('is_active.'.$ownerBillingKey, data_get($settings, $ownerBillingKey.'.is_active', true)), FILTER_VALIDATE_BOOLEAN);
@endphp

<div x-data="{
    editingOwnerBilling: @js($errors->has($ownerBillingKey.'*')),
    ownerBillingActive: @js($ownerBillingActive),
    rules: @js($ownerBillingRows),
    nextUid: {{ max(count($ownerBillingRows), collect($ownerBillingRows)->max(fn ($row) => count($row['prices'])) ?? 0) + 1 }},
    today: @js(today(config('app.timezone'))->format('Y-m-d')),
    addRule() { this.rules.push({ uid: this.nextUid++, mode: ['auto'], link: [@js(array_key_first($ownerBillingLinks))], targets: ['unit'], fee: [], amount: '', prices: [], day: ['1'], billFor: ['current'] }); },
    isManual(rule) { return rule.mode[0] === 'manual'; },
    linkLabels: @js($ownerBillingLinks),
    addPrice(rule) { rule.prices.push({ uid: this.nextUid++, properties: [], amount: '' }); },
    {{-- One entry per property; a row without a property is still sent, so saving reports it instead of dropping it. --}}
    pricesJson(rule) {
        return JSON.stringify(rule.prices.flatMap(price => (price.properties.length ? price.properties : [''])
            .map(id => ({ property_id: id, amount: price.amount }))));
    },
    nextRun(rule) {
        const [year, month, date] = this.today.split('-').map(Number);
        const on = offset => rule.day[0] === 'last' ? new Date(year, month + offset, 0) : new Date(year, month - 1 + offset, Number(rule.day[0] || 1));
        const run = on(0) > new Date(year, month - 1, date) ? on(0) : on(1);
        const billed = new Date(run.getFullYear(), run.getMonth() + (rule.billFor[0] === 'next' ? 1 : 0), 1);
        const pad = value => String(value).padStart(2, '0');
        return {
            date: `${pad(run.getDate())}/${pad(run.getMonth() + 1)}/${run.getFullYear()}`,
            month: `${pad(billed.getMonth() + 1)}/${billed.getFullYear()}`,
        };
    },
    removeRule(index) { this.rules.splice(index, 1); },
}">
<x-form.form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6">
    @csrf
    @method('PATCH')
    <input type="hidden" name="tab" value="payment">
    {{-- Always submit the section, so removing every rule clears the list. --}}
    <input type="hidden" name="{{ $ownerBillingKey }}[rules]" value="" x-bind:disabled="rules.length > 0">

    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <section>
            <header class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="text-lg font-medium text-gray-900">{{ __('Owner Auto Invoices') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">
                        {{ __('Bill the owner of every active property, unit or room each month: automatically on a chosen day, or together with the water invoices. A room without its own owner is billed to the unit owner.') }}
                    </p>
                </div>
                @canany(['super-admin', 'settings.edit payment collection'])
                <x-form.section-edit-button state="editingOwnerBilling" />
                @endcanany
            </header>

            <div class="mt-6 space-y-6">
                <div class="flex items-center justify-between gap-4">
                    <x-form.input-label id="owner_billing_active_label" for="owner_billing_active" :value="__('Auto-generate Owner Invoices')"
                        info="{{ __('Turns the Auto generate charges below on or off. Manual generate charges are only added when you press the linked generate invoice button. Invoices are never generated twice for the same place, fee type and month.') }}" />
                    <input type="hidden" name="is_active[{{ $ownerBillingKey }}]" value="0">
                    <button type="button" role="switch" aria-labelledby="owner_billing_active_label"
                        :disabled="!editingOwnerBilling" :aria-checked="ownerBillingActive"
                        @click="if (editingOwnerBilling) ownerBillingActive = !ownerBillingActive"
                        :class="[ownerBillingActive ? 'bg-indigo-600' : 'bg-gray-200', !editingOwnerBilling ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer']"
                        class="relative inline-flex h-6 w-11 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                        <span :class="ownerBillingActive ? 'translate-x-5' : 'translate-x-0'"
                            class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"></span>
                    </button>
                    <input type="checkbox" id="owner_billing_active" name="is_active[{{ $ownerBillingKey }}]" value="1" x-model="ownerBillingActive" class="hidden">
                </div>

                <x-form.input-error :messages="$errors->get($ownerBillingKey.'.rules')" />

                <p x-show="rules.length === 0" class="rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-500">
                    {{ __('No charges yet. Add a charge to start billing owners.') }}
                </p>

                {{-- One compact row per charge. Manual charges have no date of their own, so they show Link With instead. --}}
                <div x-show="rules.length > 0" class="space-y-2">
                    <template x-for="(rule, index) in rules" :key="rule.uid">
                        <div class="space-y-3 rounded-lg border border-gray-100 bg-gray-50 p-3">
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-start">
                                <div class="md:col-span-2">
                                    <x-form.input-label class="mb-1" :value="__('Mode')" :required="true"
                                        info="{{ __('Auto generate: invoices are created on the chosen day each month. Manual generate: the charge is added when you press the linked generate invoice button.') }}" />
                                    <x-form.input-select :options="$ownerBillingModes" x-model="rule.mode" disabledWhen="!editingOwnerBilling" />
                                    <input type="hidden" :name="`{{ $ownerBillingKey }}[rules][${index}][mode]`" :value="rule.mode[0] || ''" :disabled="!editingOwnerBilling">
                                </div>
                                <div class="md:col-span-2" x-show="isManual(rule)">
                                    <x-form.input-label class="mb-1" :value="__('Link With')" :required="true"
                                        info="{{ __('Utilities Reading: Preview Invoices in Enter Readings, Manage meters. The charge joins the water invoice when the owner pays both.') }}" />
                                    <x-form.input-select :options="$ownerBillingLinks" x-model="rule.link" disabledWhen="!editingOwnerBilling" />
                                    <input type="hidden" :name="`{{ $ownerBillingKey }}[rules][${index}][link_with]`" :value="rule.link[0] || ''" :disabled="!editingOwnerBilling || !isManual(rule)">
                                </div>
                                <div :class="isManual(rule) ? 'md:col-span-3' : 'md:col-span-2'">
                                    <x-form.input-label class="mb-1" :value="__('Generate For')" :required="true" />
                                    <x-form.input-select :multiple="true" :options="$ownerBillingTargets" x-model="rule.targets"
                                        disabledWhen="!editingOwnerBilling" />
                                    <template x-for="target in rule.targets" :key="target">
                                        <input type="hidden" :name="`{{ $ownerBillingKey }}[rules][${index}][targets][]`" :value="target" :disabled="!editingOwnerBilling">
                                    </template>
                                </div>
                                <div :class="isManual(rule) ? 'md:col-span-3' : 'md:col-span-2'">
                                    <x-form.input-label class="mb-1" :value="__('Fee Type')" :required="true" />
                                    <x-form.input-select :options="$ownerBillingFeeTypes ?? []" x-model="rule.fee"
                                        disabledWhen="!editingOwnerBilling" placeholder="{{ __('Select fee type') }}" />
                                    <input type="hidden" :name="`{{ $ownerBillingKey }}[rules][${index}][fee_type_id]`" :value="rule.fee[0] || ''" :disabled="!editingOwnerBilling">
                                </div>
                                <div class="md:col-span-2">
                                    <x-form.input-label class="mb-1" :value="__('Price (RM)')" :required="true"
                                        info="{{ __('The price for every property, except the ones listed under Property Prices.') }}" />
                                    <x-form.text-input type="number" min="0.01" step="0.01" required x-model="rule.amount" aria-label="{{ __('Price (RM)') }}"
                                        x-bind:name="`{{ $ownerBillingKey }}[rules][${index}][amount]`" x-bind:disabled="!editingOwnerBilling" />
                                </div>
                                <div class="md:col-span-2" x-show="!isManual(rule)">
                                    <x-form.input-label class="mb-1" :value="__('Generate On')" :required="true"
                                        info="{{ __('The day of each month the invoice is generated.') }}" />
                                    <x-form.input-select :options="$ownerBillingDays" x-model="rule.day" disabledWhen="!editingOwnerBilling" />
                                    <input type="hidden" :name="`{{ $ownerBillingKey }}[rules][${index}][billing_day]`" :value="rule.day[0] || ''" :disabled="!editingOwnerBilling || isManual(rule)">
                                </div>
                                <div class="md:col-span-2" x-show="!isManual(rule)">
                                    <x-form.input-label class="mb-1" :value="__('Invoice For')" :required="true"
                                        info="{{ __('The month the invoice is for: the month it is generated in, or the month after.') }}" />
                                    <x-form.input-select :options="$ownerBillingMonths" x-model="rule.billFor" disabledWhen="!editingOwnerBilling" />
                                    <input type="hidden" :name="`{{ $ownerBillingKey }}[rules][${index}][bill_for]`" :value="rule.billFor[0] || ''" :disabled="!editingOwnerBilling || isManual(rule)">
                                </div>
                            </div>

                            {{-- Properties that pay a different price; sent as one JSON field. --}}
                            <div class="space-y-2">
                                <input type="hidden" :name="`{{ $ownerBillingKey }}[rules][${index}][property_prices]`" :value="pricesJson(rule)" :disabled="!editingOwnerBilling">
                                <p x-show="rule.prices.length > 0" class="text-xs font-medium uppercase text-gray-600">{{ __('Property Prices') }}</p>
                                <template x-for="(price, priceIndex) in rule.prices" :key="price.uid">
                                    <div class="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-start">
                                        <div class="md:col-span-4">
                                            <x-form.input-select :multiple="true" :options="$ownerBillingProperties" x-model="price.properties" :lazyOptions="true"
                                                disabledWhen="!editingOwnerBilling" placeholder="{{ __('Select properties') }}" />
                                        </div>
                                        <div class="md:col-span-2">
                                            <x-form.text-input type="number" min="0.01" step="0.01" required x-model="price.amount"
                                                aria-label="{{ __('Property price (RM)') }}" placeholder="{{ __('Price (RM)') }}" x-bind:disabled="!editingOwnerBilling" />
                                        </div>
                                        <div class="md:col-span-2">
                                            <button type="button" x-show="editingOwnerBilling" x-cloak @click="rule.prices.splice(priceIndex, 1)"
                                                class="inline-flex h-[38px] items-center justify-center rounded-md px-2 text-sm font-medium text-rose-600 hover:bg-rose-50 focus:outline-none focus:ring-2 focus:ring-rose-500"
                                                aria-label="{{ __('Remove property price') }}">{{ __('Remove') }}</button>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <p class="text-sm text-gray-500" x-show="isManual(rule)">
                                    {{ __('Added when you generate invoices in') }} <span class="font-medium text-gray-700" x-text="linkLabels[rule.link[0]]"></span>{{ __(', for the billing month you choose there.') }}
                                </p>
                                <p class="text-sm text-gray-500" x-show="!isManual(rule)">
                                    {{ __('Next: generated on') }} <span class="font-medium text-gray-700" x-text="nextRun(rule).date"></span>
                                    {{ __('for') }} <span class="font-medium text-gray-700" x-text="nextRun(rule).month"></span>
                                </p>
                                <div class="flex items-center gap-3" x-show="editingOwnerBilling" x-cloak>
                                    @if ($ownerBillingProperties)
                                    <x-form.secondary-button size="sm" @click="addPrice(rule)">{{ __('Add Property Price') }}</x-form.secondary-button>
                                    @endif
                                    <x-form.secondary-button size="sm" @click="removeRule(index)">{{ __('Remove Charge') }}</x-form.secondary-button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                @foreach ($errors->get($ownerBillingKey.'.rules.*') as $messages)
                    <x-form.input-error :messages="$messages" />
                @endforeach

                @canany(['super-admin', 'settings.edit payment collection'])
                <div x-show="editingOwnerBilling && rules.length < {{ \App\Services\OwnerBillingService::MAX_RULES }}" x-cloak>
                    <x-form.secondary-button @click="addRule()">{{ __('Add Charge') }}</x-form.secondary-button>
                </div>
                @endcanany
            </div>
        </section>

        @canany(['super-admin', 'settings.edit payment collection'])
        <div class="mt-6 flex items-center gap-4" x-show="editingOwnerBilling" x-cloak>
            <x-form.primary-button x-bind:disabled="!editingOwnerBilling" loading="loading">{{ __('Save Owner Auto Invoices') }}</x-form.primary-button>
        </div>
        @endcanany
    </div>
</x-form.form>
</div>
