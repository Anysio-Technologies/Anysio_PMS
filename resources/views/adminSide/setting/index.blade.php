<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('System Settings') }}
        </h2>
    </x-slot>

    @php
        $utilityOnly = $utilityOnly ?? false;
        $feeTypesOnly = $feeTypesOnly ?? false;
        $personalSettingsOnly = $personalSettingsOnly ?? false;
        $canFeeTypes = !$personalSettingsOnly && isset($feeTypes) && Gate::any(['super-admin', 'fee types.view']);
        $canUtilityTariffs = !$personalSettingsOnly && !$feeTypesOnly && (Gate::any(['super-admin', 'settings.utility tab', 'settings.edit utility meter prices'])
            || (Gate::allows('utilities.tab') && Gate::allows('utilities.tariff tab')));
        $availableTabs = collect([
            'payment' => 'settings.payment tab',
            'invoice' => 'settings.recurring invoice setting',
            'lease' => 'settings.lease tab',
            'utility' => 'settings.utility tab',
            'fee-types' => 'fee types.view',
            'permissions' => 'settings.user role tab',
            'system' => 'settings.system tab',
        ])->filter(fn ($permission, $tab) => $tab === 'fee-types' ? $canFeeTypes : ((!$utilityOnly || $tab === 'utility')
            && ($tab === 'utility' ? $canUtilityTariffs : Gate::any(['super-admin', $permission]))))->keys()->all();
        $availableTabs = $personalSettingsOnly ? ['system'] : array_values(array_unique([...$availableTabs, 'system']));
        $requestedTab = session('fee_types_tab') || old('tab') === 'fee-types' ? 'fee-types' : request('tab');
        $initialTab = $personalSettingsOnly ? 'system' : ($feeTypesOnly ? 'fee-types' : (in_array($requestedTab, $availableTabs, true) ? $requestedTab : ($availableTabs[0] ?? '')));
    @endphp
    <div class="py-12" x-data="{ activeTab: @js($initialTab) }">
        <div class="max-w-page mx-auto sm:px-6 lg:px-8 space-y-6">
            @canany(['super-admin'])
            <section class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                <x-form.form method="GET" action="{{ route('admin.settings.index') }}" :autofocus="false" :preserve-settings-account="false" :data-account-id="$settingsAccountId ?? ''" @pageshow.window="loading = false" class="sm:max-w-lg">
                    <input type="hidden" name="tab" :value="activeTab">
                    <x-form.input-label for="settings-account" :value="__('Select User')" />
                    <x-form.input-select id="settings-account" name="account_id"
                        :options="($settingsAccounts ?? collect())->map(fn ($account) => ['value' => $account->id, 'label' => $account->name.' - '.$account->email.' - '.($account->role ?? '').(($account->role ?? '') === 'staff' && !empty($staffBossNames[$account->id]) ? ' ('.$staffBossNames[$account->id].')' : '')])->all()"
                        :value="$settingsAccountId ?? null" :disabled="($settingsAccounts ?? collect())->isEmpty()"
                        disabled-when="loading"
                        :placeholder="__('Select a user...')"
                        @change="if ($event.detail?.value && $event.detail.value !== $el.closest('form').dataset.accountId && !loading) {
                            loading = true;
                            const target = new URL($el.closest('form').action);
                            target.searchParams.set('account_id', $event.detail.value);
                            target.searchParams.set('tab', activeTab);
                            window.location.assign(target.href);
                        }" />
                </x-form.form>
            </section>
            @endcanany
            
            <!-- Navigation Tabs Header -->
            <div class="bg-white shadow sm:rounded-lg p-4 flex flex-wrap gap-x-4 gap-y-2 border-b border-gray-200">
                @if($feeTypesOnly)
                    @canany(['super-admin'])
                    <a href="{{ route('admin.settings.index') }}" class="py-2 px-1 border-b-2 border-transparent text-gray-500 text-sm font-medium">{{ __('Settings') }}</a>
                    @else
                    @foreach(['payment' => ['Payment', 'settings.payment tab'], 'invoice' => ['Invoice', 'settings.recurring invoice setting'], 'lease' => ['Lease', 'settings.lease tab'], 'utility' => ['Utility', 'settings.utility tab'], 'permissions' => ['Staff Role Permissions', 'settings.user role tab']] as $tab => [$label, $permission])
                        @canany(['super-admin', $permission])
                        <a href="{{ route('admin.settings.index', ['tab' => $tab]) }}" class="py-2 px-1 border-b-2 border-transparent text-gray-500 text-sm font-medium">{{ __($label) }}</a>
                        @endcanany
                    @endforeach
                    @endcanany
                @endif
                @unless($utilityOnly || $personalSettingsOnly)
                @canany(['super-admin', 'settings.payment tab'])
                <button type="button" 
                        @click="activeTab = 'payment'" 
                        :class="activeTab === 'payment' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                        class="py-2 px-1 border-b-2 font-medium text-sm transition">
                    {{ __('Payment') }}
                </button>
                @endcanany

                {{-- Invoice settings: recurring invoices and the due date every invoice uses. --}}
                @canany(['super-admin', 'settings.recurring invoice setting'])
                <button type="button"
                        @click="activeTab = 'invoice'"
                        :class="activeTab === 'invoice' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                        class="py-2 px-1 border-b-2 font-medium text-sm transition">
                    {{ __('Invoice') }}
                </button>
                @endcanany

                @canany(['super-admin', 'settings.lease tab'])
                <button type="button" 
                        @click="activeTab = 'lease'" 
                        :class="activeTab === 'lease' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                        class="py-2 px-1 border-b-2 font-medium text-sm transition">
                    {{ __('Lease') }}
                </button>
                @endcanany

                @endunless
                @if($canUtilityTariffs)
                @canany(['super-admin', 'settings.utility tab', 'settings.edit utility meter prices', 'utilities.tariff tab'])
                <button type="button"
                        @click="activeTab = 'utility'"
                        :class="activeTab === 'utility' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                        class="py-2 px-1 border-b-2 font-medium text-sm transition">
                    {{ __('Utility') }}
                </button>
                @endcanany

                @endif
                @if($canFeeTypes)
                <button type="button" @click="activeTab = 'fee-types'"
                    :class="activeTab === 'fee-types' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                    class="py-2 px-1 border-b-2 font-medium text-sm transition">{{ __('Fee Types') }}</button>
                @endif
                <button type="button" @click="activeTab = 'system'"
                    :class="activeTab === 'system' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    class="py-2 px-1 border-b-2 font-medium text-sm transition">{{ __('System') }}</button>
                @unless($utilityOnly || $personalSettingsOnly)
                @canany(['super-admin', 'settings.user role tab'])
                <button type="button" 
                        @click="activeTab = 'permissions'" 
                        :class="activeTab === 'permissions' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-750 hover:border-gray-300'"
                        class="py-2 px-1 border-b-2 font-medium text-sm transition">
                    {{ __('Staff Role Permissions') }}
                </button>
                @endcanany

                @endunless

            </div>

            <div class="space-y-6">
            <div x-show="activeTab === 'system'" x-cloak class="space-y-6">
                @include('adminSide.setting.partials.notification-preferences')
                @if(in_array(get_effective_user()?->role, [\App\Models\User::ROLE_AGENT_ADMIN, \App\Models\User::ROLE_OWNER_ADMIN], true) && !($personalSettingsOnly ?? false))
                    @canany(['super-admin', 'settings.place names setting'])
                        @include('adminSide.setting.partials.place-names')
                    @endcanany
                @endif
                @if($canManagePasskeys ?? false)
                    @canany(['super-admin', 'settings.manage passkeys'])
                        @if (\App\Services\Hub\HubMode::enabled())
                            <x-hub.account-card id="passkeys" section="account#passkeys" title="Passkeys">Passkeys now live in your Anysio account. A passkey added there signs you in to every Anysio product.</x-hub.account-card>
                        @else
                            @include('adminSide.setting.partials.passkeys')
                        @endif
                    @endcanany
                @endif
                @if(($settingsUser ?? auth()->user())->role === \App\Models\User::ROLE_ADMIN)
                    @canany(['super-admin'])
                        @include('adminSide.setting.partials.system')
                    @endcanany
                @endif
            </div>
            @if($canFeeTypes)
            <div x-show="activeTab === 'fee-types'" x-cloak>
                @include('adminSide.setting.partials.fee-types')
            </div>
            @endif

            @unless($utilityOnly || $personalSettingsOnly)
            <!-- TAB 1: LEASE SETTINGS -->
            <div x-show="activeTab === 'payment'" x-cloak class="space-y-6">
                @canany(['super-admin', 'settings.late payment setting'])
                <x-form.form method="POST" 
                            action="{{ route('admin.settings.update') }}" 
                            class="space-y-6" 
                            x-data="{ 
                                editing: false, 
                                loading: false, 
                                enabled: {{ ($settings['late_penalty_config']['is_active'] ?? false) ? 'true' : 'false' }}
                            }"
                            @submit="loading = true">
                    @csrf
                    @method('PATCH')

                    <input type="hidden" name="tab" :value="activeTab">
                    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                        <div>
                            <section>
                                <header class="flex items-center justify-between">
                                    <div>
                                        <h2 class="text-lg font-medium text-gray-900">
                                            {{ __('Late Payment Penalty') }}
                                        </h2>
                                        <p class="mt-1 text-sm text-gray-600">
                                            {{ __('Configure automated or manual late penalty rules for overdue leases.') }}
                                        </p>
                                    </div>
                                    <!-- Lock/Edit Toggle Button -->
                                    @canany(['super-admin', 'settings.edit late payment'])
                                    <x-form.section-edit-button state="editing" />
                                    @endcanany
                                </header>

                                <div class="mt-6 space-y-6">
                                    <!-- Master Toggle -->
                                    <div class="flex items-center justify-between">
                                        <x-form.input-label for="penalty_active" :value="__('Collect Penalty')" info="{{ __('Enable or disable the collection of late payment penalties.') }}" />
                                        
                                        <input type="hidden" name="is_active[late_penalty_config]" value="0">
                                        
                                        <button type="button" 
                                                role="switch" 
                                                :disabled="!editing"
                                                :aria-checked="enabled" 
                                                @click="if(editing) enabled = !enabled"
                                                :class="[
                                                    enabled ? 'bg-indigo-600' : 'bg-gray-200',
                                                    !editing ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer'
                                                ]"
                                                class="relative inline-flex h-6 w-11 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                                            <span :class="enabled ? 'translate-x-5' : 'translate-x-0'"
                                                class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"></span>
                                        </button>

                                        <input type="checkbox" id="penalty_active" name="is_active[late_penalty_config]" value="1" 
                                            x-model="enabled" 
                                            class="hidden">
                                    </div>

                                    <!-- Configuration Fields in a Grid Row Layout -->
                                    <div x-show="enabled" x-cloak class="space-y-4 border-t border-gray-100 pt-4">
                                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                            <!-- Grace Period -->
                                            <div>
                                                <x-form.input-label for="grace_period_days" :value="__('Grace Period (Days)')" info="{!! __('The first penalty is due on the due date plus the grace period. <br><br> 0 means the due date itself. 1 means the following day. Dates use Asia/Kuala_Lumpur time.') !!}"/>
                                                <x-form.text-input id="grace_period_days" name="settings[late_penalty_config][grace_period_days]" type="number" class="block w-full" value="{{ $settings['late_penalty_config']['value']['grace_period_days'] }}" min="0" x-bind:disabled="!editing" />
                                            </div>

                                            <!-- Calculation Type -->
                                            <div>
                                                <x-form.input-label for="calculation_type" :value="__('Calculation Type')" info="{!! __('<b>Fixed Amount</b>: Charge the configured amount on the penalty start date, then every frequency days.<br>Example: RM10, frequency 3: RM10 on the start date, RM20 three days later.<br><br><b>Percentage</b>: Each charge uses the configured percentage of the outstanding invoice balance. The same start date and frequency apply.') !!}"/>
                                                <x-form.input-select 
                                                    id="calculation_type" 
                                                    name="settings[late_penalty_config][calculation_type]" 
                                                    :value="data_get($settings, 'late_penalty_config.value.calculation_type')"
                                                    :options="[
                                                        ['value' => 'fixed', 'label' => __('Fixed Amount')],
                                                        //['value' => 'percentage', 'label' => __('Percentage (%)')]
                                                    ]"
                                                    class="mt-1 block w-full" 
                                                    x-bind:disabled="!editing"
                                                />
                                            </div>

                                            <!-- Frequency -->
                                            <div>
                                                <x-form.input-label for="frequency" :value="__('Penalty Frequency')" info="{!! __('The first charge applies on the penalty start date. Each additional charge applies after this many days. <br><br> Frequency 3: charges on the start date, 3 days later, 6 days later, and so on.') !!}"/>
                                                <x-form.input-select 
                                                    id="frequency" 
                                                    name="settings[late_penalty_config][frequency]" 
                                                    :value="data_get($settings, 'late_penalty_config.value.frequency')"
                                                    :options="collect(range(1, 10))->map(fn($i) => ['value' => (string)$i, 'label' => (string)$i])->toArray()"
                                                    class="mt-1 block w-full" 
                                                    x-bind:disabled="!editing"
                                                />
                                            </div>

                                            <!-- Amount -->
                                            <div>
                                                <x-form.input-label for="amount" :value="__('Amount')" info="{!! __('Enter the amount of the penalty.') !!}"/>
                                                <div class="relative rounded-md shadow-sm">
                                                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                                        <span class="text-gray-500 sm:text-sm">RM</span>
                                                    </div>
                                                    <x-form.text-input id="amount" name="settings[late_penalty_config][amount]" type="number" step="0.01" min="0" class="block w-full pl-12" value="{{ ($settings['late_penalty_config']['value']['amount'] ?? 0) / 100 }}" x-bind:disabled="!editing" />
                                                </div>
                                            </div>

                                            <!-- Maximum Amount -->
                                            <div>
                                                <x-form.input-label for="maximum_amount" :value="__('Maximum Amount')" info="{{ __('Enter the maximum amount for the penalty. 0 means no maximum.') }}"/>
                                                <div class="relative rounded-md shadow-sm">
                                                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                                        <span class="text-gray-500 sm:text-sm">RM</span>
                                                    </div>
                                                    <x-form.text-input id="maximum_amount" name="settings[late_penalty_config][maximum_amount]" type="number" step="0.01" min="0" class="block w-full pl-12" value="{{ isset($settings['late_penalty_config']['value']['maximum_amount']) ? $settings['late_penalty_config']['value']['maximum_amount'] / 100 : '' }}" x-bind:disabled="!editing" />
                                                </div>
                                            </div>

                                            <!-- Applicable Fee Type Categories (Custom Multi-Select Component) -->
                                            <div>
                                                <x-form.input-label for="applicable_categories" :value="__('Fee Type Categories')" info="{{ __('Select which fee type categories this late penalty applies to.') }}"/>
                                                
                                                <div>
                                                    @php
                                                        $selectedCategories = $settings['late_penalty_config']['value']['applicable_categories'];
                                                    @endphp

                                                    <x-form.input-select 
                                                        id="applicable_categories"
                                                        name="settings[late_penalty_config][applicable_categories]"
                                                        :multiple="true"
                                                        :options="$feeTypeCategoryOptions"
                                                        :value="$selectedCategories"
                                                        x-bind:disabled="!editing"
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            <!-- Save Button (Only shown or enabled when editing) -->
                            @canany(['super-admin', 'settings.edit late payment'])
                            <div class="mt-6 flex items-center gap-4" x-show="editing" x-cloak>
                                <x-form.primary-button x-bind:disabled="!editing" loading="loading">{{ __('Save Late Penalty Settings') }}</x-form.primary-button>
                            </div>
                            @endcanany
                        </div>
                    </div>
                </x-form.form>
                @endcanany

                <!-- Processing Fee Settings -->
                @canany(['super-admin', 'settings.payment collection setting'])
                <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6"
                    x-data="{
                        editing: false,
                        savingProcessingFee: false,
                        collectProcessingFee: @js(filter_var(old('is_active.processing_fee_config', data_get($settings, 'processing_fee_config.is_active', true)), FILTER_VALIDATE_BOOLEAN))
                    }"
                    @submit="savingProcessingFee = true">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="tab" value="payment">

                    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                        <section>
                            <header class="flex items-center justify-between">
                                <div>
                                    <h2 class="text-lg font-medium text-gray-900">{{ __('Processing Fee') }}</h2>
                                    <p class="mt-1 text-sm text-gray-600">{{ __('Set the processing fee amount and choose which payment methods incur the fee when recording a payment.') }}</p>
                                </div>
                                @canany(['super-admin', 'settings.edit payment collection'])
                                <x-form.section-edit-button state="editing" />
                                @endcanany
                            </header>

                            <div class="mt-6 space-y-6">
                                <div class="flex items-center justify-between gap-4">
                                    <x-form.input-label id="processing_fee_active_label" for="processing_fee_active" :value="__('Collect Processing Fee')" />
                                    <input type="hidden" name="is_active[processing_fee_config]" value="0">
                                    <button type="button" role="switch" aria-labelledby="processing_fee_active_label"
                                        :disabled="!editing || savingProcessingFee" :aria-checked="collectProcessingFee"
                                        @click="collectProcessingFee = !collectProcessingFee"
                                        :class="[
                                            collectProcessingFee ? 'bg-indigo-600' : 'bg-gray-200',
                                            !editing || savingProcessingFee ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer'
                                        ]"
                                        class="relative inline-flex h-6 w-11 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                                        <span :class="collectProcessingFee ? 'translate-x-5' : 'translate-x-0'"
                                            class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"></span>
                                    </button>
                                    <input type="checkbox" id="processing_fee_active" name="is_active[processing_fee_config]" value="1" x-model="collectProcessingFee" class="hidden">
                                </div>

                                <div x-show="collectProcessingFee" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4 border-t border-gray-100 pt-4">
                                    <div>
                                        <x-form.input-label for="processing_fee_amount" :value="__('Processing Fee Amount')" />
                                        <div class="relative rounded-md shadow-sm">
                                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                                <span class="text-gray-500 sm:text-sm">RM</span>
                                            </div>
                                            <x-form.text-input id="processing_fee_amount" name="settings[processing_fee_config][processing amount]"
                                                type="number" step="0.01" min="0" class="block w-full pl-12"
                                                :value="old('settings.processing_fee_config.processing amount', data_get($settings, 'processing_fee_config.value.processing amount', config('settings.processing_fee_config.processing amount', 10)))"
                                                x-bind:disabled="!editing" />
                                        </div>
                                        <x-form.input-error :messages="$errors->get('settings.processing_fee_config.processing amount')" class="mt-2" />
                                    </div>
                                    <div>
                                        <x-form.input-label for="processing_fee_payment_method" :value="__('Applicable Payment Method')" info="{{ __('Select one or more payment methods for which to collect the processing fee when recording a payment.') }}" />
                                        <x-form.input-select id="processing_fee_payment_method"
                                            name="settings[processing_fee_config][applicable_payment_method]"
                                            :multiple="true"
                                            :options="\App\Enums\PaymentMethod::options()"
                                            :value="old('settings.processing_fee_config.applicable_payment_method', data_get($settings, 'processing_fee_config.value.applicable_payment_method', config('settings.processing_fee_config.applicable_payment_method', [\App\Enums\PaymentMethod::CASH->value])))"
                                            x-bind:disabled="!editing" />
                                        <x-form.input-error :messages="$errors->get('settings.processing_fee_config.applicable_payment_method')" class="mt-2" />
                                    </div>
                                </div>
                            </div>
                        </section>

                        @canany(['super-admin', 'settings.edit payment collection'])
                        <div class="mt-6 flex items-center gap-4" x-show="editing" x-cloak>
                            <x-form.primary-button loading="savingProcessingFee">{{ __('Save Processing Fee Settings') }}</x-form.primary-button>
                        </div>
                        @endcanany
                    </div>
                </form>
                @endcanany

                <!-- OWNER AUTO INVOICES -->
                @canany(['super-admin', 'settings.payment collection setting'])
                @include('adminSide.setting.partials.owner-billing')
                @endcanany

                <!-- SEPARATE TAB SECTION: Payment Collection Rules -->
                @canany(['super-admin', 'settings.payment collection setting'])
                <x-form.form method="POST" 
                    action="{{ route('admin.settings.update') }}" 
                    class="space-y-6" 
                    x-data="{ 
                        editingPayment: false, 
                        loadingPayment: false, 
                        allowSeparate: {{ data_get($settings, 'payment_config.value.allow_unpaid_penalty', config('settings.payment_config.allow_unpaid_penalty', false)) ? 'true' : 'false' }},
                        autoPayWallet: {{ filter_var(old('payment_config.auto_pay_from_wallet', data_get($settings, 'payment_config.value.auto_pay_from_wallet', config('settings.payment_config.auto_pay_from_wallet', true))), FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }}
                    }"
                    @submit="loadingPayment = true">
                    @csrf
                    @method('PATCH')

                    <input type="hidden" name="tab" value="payment">
                    
                    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                        <section>
                            <header class="flex items-center justify-between">
                                <div>
                                    <h2 class="text-lg font-medium text-gray-900">
                                        {{ __('Payment Collection & Wallet Policy') }}
                                    </h2>
                                    <p class="mt-1 text-sm text-gray-600">
                                        {{ __('Configure wallet auto-payment and how outstanding invoice balances and late penalties are collected.') }}
                                    </p>
                                </div>
                                @canany(['super-admin', 'settings.edit payment collection'])
                                <x-form.section-edit-button state="editingPayment" />
                                @endcanany
                            </header>

                            <div class="mt-6 space-y-6">
                                <div class="flex items-center justify-between">
                                    <x-form.input-label for="allow_unpaid_penalty" :value="__('Allow Unpaid Penalty Separation')" info="{{ __('When enabled, tenants are allowed to pay just the main invoice balance. The late penalty will be generated as a separate unpaid invoice. When disabled, full payment including penalties is strictly required.') }}" />
                                    
                                    <!-- Hidden input to handle unchecked state -->
                                    <input type="hidden" name="payment_config[allow_unpaid_penalty]" value="0">
                                    
                                    <button type="button" 
                                            role="switch" 
                                            :disabled="!editingPayment"
                                            :aria-checked="allowSeparate" 
                                            @click="if(editingPayment) allowSeparate = !allowSeparate"
                                            :class="[
                                                allowSeparate ? 'bg-indigo-600' : 'bg-gray-200',
                                                !editingPayment ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer'
                                            ]"
                                            class="relative inline-flex h-6 w-11 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                                        <span :class="allowSeparate ? 'translate-x-5' : 'translate-x-0'"
                                            class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"></span>
                                    </button>

                                    <!-- Checkbox bound directly to payment_config[allow_unpaid_penalty] -->
                                    <input type="checkbox" id="allow_unpaid_penalty" name="payment_config[allow_unpaid_penalty]" value="1" 
                                        x-model="allowSeparate" 
                                        class="hidden">
                                </div>
                                <div class="flex items-center justify-between gap-4 border-t border-gray-100 pt-6">
                                    <div>
                                        <x-form.input-label id="auto_pay_from_wallet_label" for="auto_pay_from_wallet" :value="__('Auto-pay Invoices from User Wallet')" info="{{ __('Use the payer\'s spendable wallet funds to pay newly generated invoices: the tenant\'s wallet for lease invoices and the owner\'s wallet for owner invoices, including monthly recurring and owner auto invoices. After an overpayment, pay the same payer\'s earlier unpaid invoices (same lease, or same owner), oldest first, skipping refund-locked invoices. Reserved refund funds are protected. A summary shows the invoices and amounts paid.') }}" />
                                        <x-form.input-error :messages="$errors->get('payment_config.auto_pay_from_wallet')" class="mt-2" />
                                    </div>
                                    <input type="hidden" name="payment_config[auto_pay_from_wallet]" value="0">
                                    <button type="button" role="switch" aria-labelledby="auto_pay_from_wallet_label"
                                        :disabled="!editingPayment" :aria-checked="autoPayWallet"
                                        @click="if(editingPayment) autoPayWallet = !autoPayWallet"
                                        :class="[
                                            autoPayWallet ? 'bg-indigo-600' : 'bg-gray-200',
                                            !editingPayment ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer'
                                        ]"
                                        class="relative inline-flex h-6 w-11 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                                        <span :class="autoPayWallet ? 'translate-x-5' : 'translate-x-0'"
                                            class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"></span>
                                    </button>
                                    <input type="checkbox" id="auto_pay_from_wallet" name="payment_config[auto_pay_from_wallet]" value="1" x-model="autoPayWallet" class="hidden">
                                </div>
                            </div>
                        </section>

                        @canany(['super-admin', 'settings.edit payment collection'])
                        <div class="mt-6 flex items-center gap-4" x-show="editingPayment" x-cloak>
                            <x-form.primary-button x-bind:disabled="!editingPayment" loading="loadingPayment">{{ __('Save Payment Settings') }}</x-form.primary-button>
                        </div>
                        @endcanany
                    </div>
                </x-form.form>
                @endcanany
            </div>

            <!-- TAB: INVOICE SETTINGS -->
            @canany(['super-admin', 'settings.recurring invoice setting'])
            <div x-show="activeTab === 'invoice'" x-cloak class="space-y-6">
                @include('adminSide.setting.partials.recurring-invoice')
                @include('adminSide.setting.partials.invoice-due-date')
                @include('adminSide.setting.partials.payment-order')
                @include('adminSide.setting.partials.statement-note')
            </div>
            @endcanany

            <!-- TAB 2: LEASE SETTINGS -->
            <div x-show="activeTab === 'lease'" x-cloak class="space-y-6">

                <!-- 2. PENDING RENEWAL SETTINGS FORM -->
                @canany(['super-admin', 'settings.pending renewal setting'])
                <x-form.form 
                    method="POST" 
                    action="{{ route('admin.settings.update') }}" 
                    class="space-y-6" 
                    x-data="{ loading: false, editingPendingRenewal: false }" 
                    @submit="loading = true"
                >
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="tab" value="lease">

                    <div class="bg-white border border-gray-200 rounded-lg p-4 sm:p-6 shadow-sm space-y-6"
                        x-data="{
                            config: @js(
                                data_get($settings, 'pending_renewal_config.value') 
                                ?? data_get($settings, 'pending_renewal_config') 
                            ),
                            init() {
                                if (this.config.days === undefined) {
                                    this.config.days = this.calculateDays();
                                }
                            },
                            get number() { return this.config.number ?? 2; },
                            set number(val) { 
                                this.config.number = val; 
                                this.config.days = this.calculateDays(); 
                            },
                            get mode() { return this.config.mode ?? 'months'; },
                            set mode(val) { 
                                this.config.mode = val; 
                                this.config.days = this.calculateDays(); 
                            },
                            get days() { return this.config.days ?? this.calculateDays(); },
                            set days(val) { this.config.days = val; },
                            updateMode(newMode) {
                                this.mode = newMode;
                            },
                            calculateDays() {
                                let val = parseInt(this.config.number) || 0;
                                if (this.config.mode === 'months') return val * 30;
                                if (this.config.mode === 'years') return val * 365;
                                return val;
                            }
                        }">
                        
                        <header class="flex items-center justify-between">
                            <div>
                                <h3 class="text-md font-medium text-gray-950">{{ __('Pending Renewal Settings') }}</h3>
                                <p class="mt-0.5 text-sm text-gray-600">{{ __('Configure the notice period before lease expiry to flag leases as pending renewal.') }}</p>
                            </div>
                            @canany(['super-admin', 'settings.edit pending renewal'])
                            <x-form.section-edit-button state="editingPendingRenewal" />
                            @endcanany
                        </header>

                        <div class="grid grid-cols-1 md:grid-cols-1 gap-6 pt-2">
                            <div class="p-4 border border-gray-100 bg-gray-50 rounded-lg space-y-4">
                                <x-form.input-label :value="__('Pending Renewal Notice Period')" info="{!! __('Period prior to lease end date when the system automatically shifts the lease status to pending renewal. <br><br> Example: <br> 3 months mean 90 days before lease end date, lease will be flagged as pending renewal.') !!}"/>
                                
                                <input type="hidden" name="pending_renewal_config[number]" x-bind:value="number">
                                <input type="hidden" name="pending_renewal_config[mode]" x-bind:value="mode">

                                <div class="flex items-center gap-2">
                                    <x-form.text-input type="number" 
                                        x-model="number" 
                                        x-bind:min="1" 
                                        x-bind:max="mode === 'days' ? 365 : (mode === 'months' ? 12 : null)"
                                        class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100 disabled:text-gray-500"
                                        x-bind:disabled="!editingPendingRenewal">
                                    </x-form.text-input>

                                    <div class="w-48 shrink-0">
                                        <x-form.input-select 
                                            id="pending_renewal_unit"
                                            name="pending_renewal_config[mode]"
                                            :value="data_get($settings, 'pending_renewal_config.mode', 'months')"
                                            @change="updateMode($event.detail ? $event.detail.value : $event.target.value)"
                                            :options="[
                                                ['value' => 'days', 'label' => __('Days (Max 365)')],
                                                ['value' => 'months', 'label' => __('Months (Max 12)')],
                                                ['value' => 'years', 'label' => __('Years')],
                                            ]"
                                            class="block w-full"
                                            x-bind:disabled="!editingPendingRenewal"
                                        />
                                    </div>
                                </div>
                                
                                <div class="space-y-1">
                                    <div class="flex items-center px-1">
                                        <p class="text-xs font-medium text-gray-900">
                                            <span x-text="days || 0"></span> Days
                                        </p>
                                        <input type="hidden" name="pending_renewal_config[days]" x-model="days">
                                    </div>
                                </div>
                            </div>
                        </div>

                        @canany(['super-admin', 'settings.edit pending renewal'])
                        <div class="flex items-center gap-4 pt-2" x-show="editingPendingRenewal" x-cloak>
                            <x-form.primary-button x-bind:disabled="!editingPendingRenewal" loading="loading">
                                {{ __('Save Pending Renewal Settings') }}
                            </x-form.primary-button>
                        </div>
                        @endcanany
                    </div>
                </x-form.form>
                @endcanany

                @if(in_array(get_effective_user()?->role, [\App\Models\User::ROLE_AGENT_ADMIN, \App\Models\User::ROLE_OWNER_ADMIN], true))
                    @canany(['super-admin', 'settings.agreement fields setting'])
                        @include('adminSide.setting.partials.agreement-fields')
                    @endcanany
                @endif

            </div>

            @endunless
            @if($canUtilityTariffs)
            @canany(['super-admin', 'settings.utility tab', 'settings.edit utility meter prices', 'utilities.tariff tab'])
            <div x-show="activeTab === 'utility'" x-cloak class="space-y-6">
                @include('adminSide.setting.partials.utility-payer')
                @include('adminSide.setting.partials.meter-reading-format')
                @include('adminSide.setting.partials.utility-meter-prices')
            </div>
            @endcanany
            @endif

            @unless($utilityOnly || $personalSettingsOnly)
            @canany(['super-admin'])
                @if(in_array($settingsUser->role ?? null, [\App\Models\User::ROLE_AGENT_ADMIN, \App\Models\User::ROLE_OWNER_ADMIN], true))
                    <div x-show="activeTab === 'permissions'" x-cloak>
                        @include('adminSide.setting.account-permissions', ['account' => $settingsUser])
                    </div>
                @endif
            @endcanany
            @canany(['super-admin', 'settings.user role tab'])
                @include('adminSide.setting.partials.staff-role-permissions')
            @endcanany


            <!-- TAB 5: OTHER SETTINGS -->
            <div x-show="activeTab === 'other'" x-cloak>
                <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6">
                    @csrf
                    @method('PATCH')

                    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                        <div class="max-w-xl">
                            <h2 class="text-lg font-medium text-gray-900">{{ __('Other Settings') }}</h2>
                            <p class="mt-1 text-sm text-gray-600">{{ __('Miscellaneous system-wide preferences.') }}</p>
                            <p class="mt-1 text-sm text-gray-600">{{ __('Coming Soon...') }}</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-4">
                        <x-form.primary-button loading="loading">{{ __('Save Other Settings') }}</x-form.primary-button>
                    </div>
                </form>
            </div>

            @endunless
            </div>
        </div>
    </div>
</x-app-layout>
