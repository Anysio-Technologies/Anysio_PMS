<x-app-layout>
    <div class="py-12 bg-gray-50 min-h-screen font-sans">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">

            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
                <div>
                    <nav class="flex mb-2" aria-label="Breadcrumb">
                        <a href="{{ route('admin.leases.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-700 flex items-center transition-colors">
                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                            </svg>
                            Back to Leases List
                        </a>
                    </nav>
                    <h1 class="text-3xl font-bold text-slate-900 tracking-tight">Create Lease</h1>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-lg overflow-hidden border border-gray-100">
                <x-form.form method="POST" action="{{ route('admin.leases.store') }}">
                    @csrf
                    <input type="hidden" name="status" value="New">
                    <div class="p-8 space-y-8">
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                            <div id="tenant_field" class="md:col-span-4">
                                <x-form.input-label value="Select Tenant" :required="true" class="mb-1" />
                                <x-form.input-select
                                    name="tenant_id"
                                    id="tenant_id"
                                    :options="$tenants"
                                    valueField="id"
                                    labelField="user.name"
                                    :value="old('tenant_id')"
                                />
                                <x-form.input-error :messages="$errors->get('tenant_id')" class="mt-1" />
                            </div>

                            {{-- 2. Select Lease --}}
                            <div id="lease_select_container" class="md:col-span-3 hidden">
                                <div class="relative">
                                    <x-form.input-label value="Select Existing Lease" :required="true" class="mb-1" />
                                    <x-form.input-select 
                                        name="lease_id" 
                                        id="lease_id"
                                        value="{{ old('lease_id') }}"
                                        :options="$modalLeases"
                                        value-field="id"
                                        label-field="computed_label"
                                        class="mt-1 block w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 shadow-sm"
                                        @change="window.handleLeaseChange($event)"
                                    />
                                    @error('lease_id')
                                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                        </div>

                        <div id="property_select_type" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            {{-- 1. 左邊：選擇租賃類型 --}}
                            <div>
                               <x-form.input-label value="Select Properties Type" :required="true" class="mb-1" />
                                <x-form.input-select
                                    name="lease_selection"
                                    id="lease_selection"
                                    :options="[
                                        'property' => 'Entire Property',
                                        'unit' => 'Specific Unit',
                                        'room' => 'Specific Room'
                                    ]"
                                    :value="old('lease_selection', 'property')"
                                    @change="toggleLeaseInput()"
                                />
                            </div>

                            {{-- 2. 右邊：動態切換的 Select Fields --}}
                            <div>
                                <div id="property_field" class="lease-field">
                                    <x-form.input-label value="Select Property" :required="true" class="mb-1" />
                                    <x-form.input-select
                                        name="property_id"
                                        id="property_select_input"
                                        :options="$properties"
                                        valueField="id"
                                        labelField="display_name"
                                        :value="old('property_id')"
                                        @change="filterTemplates()"
                                    />
                                    <x-form.input-error :messages="$errors->get('property_id')" class="mt-1" />
                                </div>

                                <div id="unit_field" class="lease-field hidden">
                                    <x-form.input-label value="Select Unit" :required="true" class="mb-1" />
                                    <x-form.input-select
                                        name="unit_id"
                                        id="unit_select_input"
                                        :options="$units"
                                        valueField="id"
                                        labelField="display_label"
                                        :value="old('unit_id')"
                                        @change="filterTemplates()"
                                    />
                                    <x-form.input-error :messages="$errors->get('unit_id')" class="mt-1" />
                                </div>

                                <div id="room_field" class="lease-field hidden">
                                    <x-form.input-label value="Select Room" :required="true" class="mb-1" />
                                    <x-form.input-select
                                        name="room_id"
                                        id="room_select_input"
                                        :options="$rooms"
                                        valueField="id"
                                        labelField="display_name"
                                        :value="old('room_id')"
                                        @change="filterTemplates()"
                                    />
                                    <x-form.input-error :messages="$errors->get('room_id')" class="mt-1" />
                                </div>
                            </div>
                        </div>

                        <div id="date_section" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-form.input-label value="Start Date" :required="true" class="mb-1" />
                                <x-form.date-input id="start-date" name="start_date" :value="old('start_date')" />
                                <x-form.input-error :messages="$errors->get('start_date')" class="mt-1" />
                            </div>

                            <div>
                                <x-form.input-label value="End Date" :required="true" class="mb-1" />
                                <x-form.date-input id="end-date" name="end_date" :value="old('end_date')" />
                                <x-form.input-error :messages="$errors->get('end_date')" class="mt-1" />
                            </div>
                        </div>

                        <div id="check_out_section" class="mt-4 hidden">
                            <x-form.input-label value="Check Out Date" class="mb-1" />
                            <x-form.date-input id="check-out-date" name="checked_out_at" :value="old('checked_out_at')" />
                            <x-form.input-error :messages="$errors->get('checked_out_at')" class="mt-1" />
                        </div>

                        <div id="agreement_end_section" class="mt-4 hidden">
                            <x-form.input-label value="Agreement Ended Date" class="mb-1" />
                            <x-form.date-input id="agreement-end-date" name="agreement_ended_at" :value="old('agreement_ended_at')" />
                            <x-form.input-error :messages="$errors->get('agreement_ended_at')" class="mt-1" />
                        </div>

                        <div id="agreement_template_section" class="mt-4">
                            <div class="flex justify-between items-center mb-1">
                                <x-form.input-label value="Agreements Template" :required="true" />
                                <button type="button" id="preview-btn" class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 hover:text-indigo-800 transition-colors uppercase tracking-wider">
                                    <span class="preview-loading-spinner hidden" aria-hidden="true">
                                        <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-indigo-600" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                    </span>
                                    Preview Template
                                </button>
                            </div>
                            
                            {{-- Options are narrowed to the chosen place's owner (and your own) by filterTemplates() below. --}}
                            <x-form.input-select
                                name="document_id"
                                id="document_id"
                                placeholder="-- Select Template --"
                                :options="$templates->map(fn ($template) => [
                                    'value' => (string) $template->id,
                                    'label' => $template->title . ' (v' . $template->version . ') - ' . ($template->user?->name ?? 'N/A'),
                                ])->values()->all()"
                                :value="old('document_id')"
                            />
                            
                            <x-form.input-error :messages="$errors->get('document_id')" class="mt-1" />

                            <x-leases.premises-use-field :templates="$templates" />
                        </div>


                        <div class="space-y-4 border-t border-gray-200 pt-6">
                            <div class="flex justify-between items-center">
                                <x-form.input-label value="Lease Charges & Deposits" :required="true" />
                                <button type="button" onclick="addChargeRow()" class="px-3 py-1.5 bg-indigo-50 text-indigo-600 text-xs font-semibold rounded-lg hover:bg-indigo-100 transition-colors">
                                    + Add Charge Item
                                </button>
                            </div>

                            @php
                                    $chargeTypeOptions = collect()
                                        ->concat($rentFeeTypes->map(fn($fee) => ['value' => (string) $fee->id, 'label' => $fee->name]))
                                        ->concat($serviceFeeTypes->map(fn($fee) => ['value' => (string) $fee->id, 'label' => $fee->name . ' (Service)']))
                                        ->concat($depositFeeTypes->map(fn($fee) => ['value' => (string) $fee->id, 'label' => $fee->name . ' (Deposit)']))
                                        ->concat($managementFeeTypes->map(fn($fee) => ['value' => (string) $fee->id, 'label' => $fee->name . ' (Management)']));
                                @endphp
                                <template id="charge-type-select-template">
                                    <x-form.input-select name="charges[__CHARGE_INDEX__][fee_type_id]"
                                        :options="$chargeTypeOptions" placeholder="-- Select Fee Type --" />
                                </template>
                                <div id="charges-container" class="space-y-4">
                                <div class="charge-row rounded-lg border border-gray-200 bg-gray-50 p-4">
                                    <div class="flex justify-between items-center mb-2">
                                        <span class="text-xs font-semibold text-gray-500 tracking-wider">CHARGE ITEM #1</span>
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <x-form.input-label value="Charge Type" class="mb-1 text-xs" info="You may hide the charge type if not using it in 'Setting (Lease Settings)'"/>
                                            <x-form.input-select name="charges[0][fee_type_id]"
                                                    :options="$chargeTypeOptions" placeholder="-- Select Fee Type --"
                                                    :value="old('charges.0.fee_type_id')" />
                                        </div>

                                        <div>
                                            <x-form.input-label value="Amount (RM)" class="mb-1 text-xs" />
                                            <x-form.text-input oninput="this.value = this.value.replace(/[^0-9]/g, '')" 
                                                inputmode="numeric"
                                                @wheel="$event.preventDefault()" 
                                                name="charges[0][amount]" 
                                                placeholder="0.00" 
                                                class="w-full text-sm" 
                                            />
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <x-form.input-error :messages="$errors->get('charges')" class="mt-1" />
                        </div>

                        <x-leases.bring-forward-notice />

                    </div>

                    <div class="px-8 py-5 bg-white border-t border-gray-100 flex items-center justify-end">
                        <x-form.primary-button type="submit" loading="loading" class="px-5 py-2.5">
                            Create Lease
                        </x-form.primary-button>
                    </div>
                </x-form.form>
            </div>
        </div>
    </div>

@push('scripts')
    @php
        $jsRentFees = $rentFeeTypes->map(fn($f) => ['id' => $f->id, 'name' => $f->name])->values();
        $jsDepositFees = $depositFeeTypes->map(fn($f) => ['id' => $f->id, 'name' => $f->name])->values();
        
        $premisesUse = app(\App\Services\PremisesUseService::class);
        
        $premisesRule = $premisesUse->rule(get_effective_user());
        $premisesDefaultTemplateId = \App\Services\PremisesUseService::defaultTemplateId($premisesRule, $templates);
        
        $jsTemplates = $templates->map(fn($t) => [
            'id' => (string) $t->id, 
            'title' => $t->title, 
            'content' => $t->html_template,
            'user_id' => (string) ($t->user_id ?? ''),
            'uses_premises' => $premisesUse->templateUsesIt($t),
        ])->keyBy('id');

        $jsTenants = $tenants->map(fn($t) => [
            'id' => (string) $t->id,
            'name' => $t->user?->name ?? 'N/A',
            'ic_number' => $t->ic_number ?? 'N/A',
        ])->keyBy('id');

        $jsProperties = $properties->map(fn($p) => [
            'id' => (string) $p->id,
            'name' => $p->display_name,
            'full_address' => $p->full_address ?? 'N/A',
            'owner_name' => $p->owner?->name ?? 'N/A',
            'owner_ic' => $p->owner?->owner?->ic_number ?? ($p->owner?->ic_number ?? 'N/A'),
            'owner_id' => (string) ($p->owner?->id ?? 'N/A'),
        ])->keyBy('id');

        $jsUnits = $units->map(fn($u) => [
            'id' => (string) $u->id,
            'name' => $u->display_name,
            'full_address' => $u->full_address ?? 'N/A',
            'owner_name' => $u->owner?->name ?? 'N/A',
            'owner_ic' => $u->owner?->owner?->ic_number ?? ($u->owner?->ic_number ?? 'N/A'),
            'owner_id' => (string) ($u->owner?->id ?? 'N/A'),
            'premises_use' => \App\Services\PremisesUseService::placeMatches($u, $premisesRule),
        ])->keyBy('id');

        $jsRooms = $rooms->map(fn($r) => [
            'id' => (string) $r->id,
            'name' => $r->display_name,
            'full_address' => $r->full_address ?? 'N/A',
            'owner_name' => $r->unit?->owner?->name ?? 'N/A',
            'owner_ic' => $r->unit?->owner?->owner?->ic_number ?? ($r->unit?->owner?->ic_number ?? 'N/A'),
            'owner_id' => (string) ($r->unit?->owner?->id ?? 'N/A'),
            'premises_use' => \App\Services\PremisesUseService::placeMatches($r, $premisesRule),
        ])->keyBy('id');
    @endphp

    <script type="application/json" id="templates-json">
        {!! json_encode($jsTemplates, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}
    </script>

    <div id="server-data" class="hidden" style="display: none;"
        data-create-url="{{ route('admin.leases.create') }}"
        data-rent-fees="{{ json_encode($jsRentFees) }}"
        data-deposit-fees="{{ json_encode($jsDepositFees) }}"
        data-all-leases="{{ json_encode($modalLeases->keyBy('id')) }}"
        data-preview-data="{{ json_encode($leasePreviewData->keyBy('id')) }}"
        data-tenants="{{ json_encode($jsTenants) }}"
        data-properties="{{ json_encode($jsProperties) }}"
        data-units="{{ json_encode($jsUnits) }}"
        data-rooms="{{ json_encode($jsRooms) }}">
    </div>

    <script>
        // ==========================================
        // 0. 從 HTML 讀取安全的 Server 資料
        // ==========================================
        const serverDataEl = document.getElementById('server-data');
        const createUrl = serverDataEl.getAttribute('data-create-url');
        const rentFeeTypes = JSON.parse(serverDataEl.getAttribute('data-rent-fees') || '[]');
        const depositFeeTypes = JSON.parse(serverDataEl.getAttribute('data-deposit-fees') || '[]');
        const allLeases = JSON.parse(serverDataEl.getAttribute('data-all-leases') || '{}');
        const leasePreviewData = window.leasePreviewData = JSON.parse(serverDataEl.getAttribute('data-preview-data') || '{}');
        
        const allTenants = JSON.parse(serverDataEl.getAttribute('data-tenants') || '{}');
        const allProperties = JSON.parse(serverDataEl.getAttribute('data-properties') || '{}');
        const allUnits = JSON.parse(serverDataEl.getAttribute('data-units') || '{}');
        const allRooms = JSON.parse(serverDataEl.getAttribute('data-rooms') || '{}');

        const templatesJsonEl = document.getElementById('templates-json');
        const allTemplates = templatesJsonEl ? JSON.parse(templatesJsonEl.textContent) : {};

        // ==========================================
        // 1. Dynamic Charge Row Management
        // ==========================================
        let chargeIndex = 1;

        function addChargeRow() {
            const container = document.getElementById('charges-container');
            const selectHtml = document.getElementById('charge-type-select-template').innerHTML
                .replaceAll('__CHARGE_INDEX__', String(chargeIndex));

            const newRow = document.createElement('div');
            newRow.className = 'charge-row rounded-lg border border-gray-200 bg-gray-50 p-4';
            newRow.innerHTML = `
                <div class="flex justify-between items-center mb-2">
                    <span class="text-xs font-semibold text-gray-500 tracking-wider">
                        CHARGE ITEM #${container.querySelectorAll('.charge-row').length + 1}
                    </span>
                    <button type="button" class="text-sm text-red-600 hover:text-red-800" onclick="removeChargeRow(this)">
                        Remove
                    </button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block uppercase font-medium text-sm text-gray-700 mb-1 text-xs">Charge Type</label>
                        ${selectHtml}
                    </div>
                    <div>
                        <label class="block uppercase font-medium text-sm text-gray-700 mb-1 text-xs">Amount (RM)</label>
                        <input type="text" name="charges[${chargeIndex}][amount]" placeholder="0.00" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm w-full text-sm" required>
                    </div>
                </div>
            `;
            container.appendChild(newRow);
            chargeIndex++;
        }

        function removeChargeRow(button) {
            const row = button.closest('.charge-row');
            const container = document.getElementById('charges-container');
            if (container.querySelectorAll('.charge-row').length > 1) {
                row.remove();
            } else {
                window.showErrorModal('You must have at least one charge item.');
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            const startInput = document.querySelector('#start-date');
            const endInput = document.querySelector('#end-date');

            if (startInput && endInput) {
                const startPicker = startInput._flatpickr;
                const endPicker = endInput._flatpickr;

                function syncDateConstraints() {
                    if (startPicker && startPicker.selectedDates.length > 0) {
                        endPicker.set('minDate', startPicker.selectedDates[0]);
                    }
                }

                syncDateConstraints();

                startPicker.config.onChange.push(function(selectedDates) {
                    if (selectedDates.length > 0) {
                        endPicker.set('minDate', selectedDates[0]);
                    }
                });
            }
        });

        function toggleLeaseInput() {
            const leaseSelection = document.getElementById('lease_selection');
            if (!leaseSelection) return;

            const selectedType = leaseSelection.value;
            const fields = document.querySelectorAll('.lease-field');

            fields.forEach(field => {
                const select = field.querySelector('select');
                const input = field.querySelector('input');
                const isActive = field.id === `${selectedType}_field`;

                if (isActive) {
                    field.classList.remove('hidden');
                    if (select) select.disabled = false;
                    if (input) input.disabled = false;
                } else {
                    field.classList.add('hidden');
                    if (select) { select.disabled = true; select.value = ''; }
                    if (input) { input.disabled = true; input.value = ''; }
                }
            });

            filterTemplates();
        }

        function toggleLeaseSelect() {
            console.log("toggleLeaseSelect function executed successfully.");

            const statusSelect = document.getElementById('lease-status');
            const newStatus = statusSelect?.value || 'New';
            console.log("Current selected status:", newStatus);

            const sections = {
                'lease_select_container': ['Renew', 'Check Out', 'End Agreement'].includes(newStatus),
                'property_select_type': newStatus === 'New',
                'tenant_field': newStatus === 'New',
                'date_section': ['New', 'Renew'].includes(newStatus),
                'bring_forward_notice': newStatus === 'Renew',
                'check_out_section': newStatus === 'Check Out',
                'agreement_end_section': newStatus === 'End Agreement',
                'agreement_template_section': ['New', 'Renew'].includes(newStatus)
            };

            Object.keys(sections).forEach(id => {
                const el = document.getElementById(id);
                if (!el) {
                    console.log(`Section element missing from DOM: ${id}`);
                    return;
                }
                const isVisible = sections[id];
                el.classList.toggle('hidden', !isVisible);
                el.querySelectorAll('input, select, textarea').forEach(input => {
                    input.disabled = !isVisible;
                });
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            console.log("DOM fully loaded. Triggering lease handlers.");
            if (typeof toggleLeaseInput === 'function') {
                toggleLeaseInput();
            }
            
            // 🌟 Ensure status toggle runs immediately, and once more after a tiny delay 
            // to catch any dynamic select components initializing their values
            toggleLeaseSelect();
            setTimeout(() => {
                toggleLeaseSelect();
            }, 50);
        });

        // ==========================================
        // 🌟 4. 暴力且絕對有效的 Scroll 解鎖器
        // ==========================================
        document.addEventListener('click', function(e) {
            setTimeout(() => {
                const modalEl = document.getElementById('preview-modal');
                if (!modalEl || modalEl.classList.contains('hidden') || getComputedStyle(modalEl).display === 'none') {
                    if (document.body.style.overflow === 'hidden') {
                        document.body.style.overflow = '';
                    }
                }
            }, 150);
        });

        // ESC 鍵關閉的解鎖
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                setTimeout(() => {
                    const modalEl = document.getElementById('preview-modal');
                    if (modalEl) {
                        modalEl.classList.add('hidden');
                        modalEl.style.display = '';
                    }
                    document.body.style.overflow = '';
                }, 100);
            }
        });

        // ==========================================
        // 5. Agreement Preview Template Handler
        // ==========================================
        document.addEventListener('DOMContentLoaded', function() {
            const previewBtn = document.getElementById('preview-btn');
            const agreementSelect = document.getElementById('document_id');

            if (!previewBtn) return;

            function generateLegacyPreviewContent() {
                if (!agreementSelect || !agreementSelect.value) {
                    window.showErrorModal("You have not selected an agreement template yet. Choose one, then click Preview Template again.", "No template selected");
                    return null;
                }

                const selectedTemplateId = String(agreementSelect.value);
                const templateData = allTemplates[selectedTemplateId];

                if (!templateData || !templateData.content || templateData.content.trim() === '') {
                    window.showErrorModal("The selected template has no content. Choose another template or add content to it in Settings.");
                    return null;
                }

                let content = templateData.content;
                const title = templateData.title;

                // 🌟 新增：全面支援所有押金與管理費變數
                const replacements = {
                    '{tenant_name}': 'N/A',
                    '{tenant_ic}': 'N/A',
                    '{owner_name}': 'N/A',
                    '{owner_ic}': 'N/A',
                    '{owner_id}': 'N/A', 
                    '{property_name}': 'N/A',
                    '{property_type}': 'N/A',
                    '{property_address}': 'N/A',
                    '{start_date}': 'N/A',
                    '{end_date}': 'N/A',
                    '{check_out_date}': 'N/A',
                    '{end_agreement_date}': 'N/A',
                    '{rent_price}': '0.00',
                    '{security_deposit}': '0.00',
                    '{utilities_deposit}': '0.00',
                    '{combined_deposit}': '0.00',
                    '{total_deposit}': '0.00',
                    '{management_fee}': '0.00'
                };

                const sd = document.getElementById('start-date');
                if (sd && sd.value) replacements['{start_date}'] = sd.value;

                const ed = document.getElementById('end-date');
                if (ed && ed.value) replacements['{end_date}'] = ed.value;

                const cod = document.getElementById('check-out-date');
                if (cod && cod.value) replacements['{check_out_date}'] = cod.value;

                const aed = document.getElementById('agreement-end-date');
                if (aed && aed.value) replacements['{end_agreement_date}'] = aed.value;

                const firstAmountInput = document.querySelector('input[name="charges[0][amount]"]');
                if (firstAmountInput && firstAmountInput.value) {
                    replacements['{rent_price}'] = firstAmountInput.value;
                }

                // 🌟 核心計算邏輯：自動分類並加總所有費用
                let securitySum = 0;
                let utilitiesSum = 0;
                let combinedSum = 0;
                let totalDepositSum = 0;
                let managementSum = 0;

                document.querySelectorAll('.charge-row').forEach(row => {
                    const select = row.querySelector('input[name$="[fee_type_id]"]');
                    const amountInput = row.querySelector('input[name$="[amount]"]');
                    
                    if (select && amountInput && amountInput.value) {
                        const opt = (@json($chargeTypeOptions)).find(option => String(option.value) === String(select.value));
                        if(opt) {
                            const text = opt.label.toLowerCase();
                            const amount = parseFloat(amountInput.value || 0);

                            // 如果選項包含 (deposit)
                            if (text.includes('(deposit)')) {
                                totalDepositSum += amount;
                                
                                if (text.includes('security and utilities')) {
                                    combinedSum += amount;
                                } else if (text.includes('security')) {
                                    securitySum += amount;
                                } else if (text.includes('utilities')) {
                                    utilitiesSum += amount;
                                }
                            }

                            // 如果選項包含 (management)
                            if (text.includes('(management)')) {
                                managementSum += amount;
                            }
                        }
                    }
                });

                // 將計算結果寫入 replacements
                replacements['{security_deposit}'] = securitySum.toFixed(2);
                replacements['{utilities_deposit}'] = utilitiesSum.toFixed(2);
                replacements['{combined_deposit}'] = combinedSum.toFixed(2);
                replacements['{total_deposit}'] = totalDepositSum.toFixed(2);
                replacements['{management_fee}'] = managementSum.toFixed(2);

                // --- 以下為基本屬性與關聯替換保持原樣 ---
                const statusSelect = document.getElementById('lease-status');
                const isRenew = statusSelect && statusSelect.value !== 'New';

                if (isRenew) {
                    const leaseIdSelect = document.getElementById('lease_id');
                    if (leaseIdSelect && leaseIdSelect.value) {
                        const leaseId = leaseIdSelect.value;
                        const previewData = leasePreviewData[leaseId];
                        const opt = leaseIdSelect.options[leaseIdSelect.selectedIndex];

                        if (opt) {
                            replacements['{property_name}'] = opt.dataset.propertyName || previewData?.leasable_name || 'N/A';
                            replacements['{property_address}'] = opt.dataset.propertyAddress || previewData?.leasable_address || 'N/A';
                            replacements['{owner_name}'] = opt.dataset.ownerName || previewData?.owner_data?.name || 'N/A';
                            replacements['{owner_ic}'] = opt.dataset.ownerIc || previewData?.owner_data?.ic_number || 'N/A';
                            replacements['{owner_id}'] = opt.dataset.ownerId || previewData?.owner_data?.id || 'N/A';
                            replacements['{property_type}'] = (opt.dataset.propertyType || '').toUpperCase();

                            const match = opt.text.match(/^\s*(.+?)\s*\((.+?)\)/);
                            if (match) {
                                replacements['{tenant_name}'] = match[1].trim();
                                replacements['{tenant_ic}'] = match[2].trim();
                            }
                        }
                    }
                } else {
                    const tenantSelect = document.getElementById('tenant_id');
                    if (tenantSelect && tenantSelect.value && allTenants[tenantSelect.value]) {
                        const t = allTenants[tenantSelect.value];
                        replacements['{tenant_name}'] = t.name || 'N/A';
                        replacements['{tenant_ic}'] = t.ic_number || 'N/A';
                    }

                    const leaseSelectionEl = document.getElementById('lease_selection');
                    if (leaseSelectionEl) {
                        const leaseType = leaseSelectionEl.value;
                        replacements['{property_type}'] = leaseType.toUpperCase();

                        const activeSelect = document.getElementById(`${leaseType}_select_input`);
                        if (activeSelect && activeSelect.value) {
                            const targetId = activeSelect.value;
                            let targetData = null;

                            if (leaseType === 'property') targetData = allProperties[targetId];
                            else if (leaseType === 'unit') targetData = allUnits[targetId];
                            else if (leaseType === 'room') targetData = allRooms[targetId];

                            if (targetData) {
                                replacements['{property_name}'] = targetData.name || 'N/A';
                                replacements['{property_address}'] = targetData.full_address || 'N/A';
                                replacements['{owner_name}'] = targetData.owner_name || 'N/A';
                                replacements['{owner_ic}'] = targetData.owner_ic || 'N/A';
                                replacements['{owner_id}'] = targetData.owner_id || 'N/A';
                            }
                        }
                    }
                }

                Object.keys(replacements).forEach(placeholder => {
                    const val = replacements[placeholder] && replacements[placeholder].trim() !== '' 
                                ? replacements[placeholder] 
                                : 'N/A';
                    
                    const coreName = placeholder.replace(/[{}]/g, '').trim();
                    const safeVal = String(val).replace(/[&<>"']/g, char => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));

                    const safeCoreName = coreName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                    const textRegex = new RegExp(`(?:\\{|&#123;|&lcub;){1,2}(?:[\\s\\u200B\\u200C\\u200D\\uFEFF&nbsp;]|<[^>]*>)*${safeCoreName}(?:[\\s\\u200B\\u200C\\u200D\\uFEFF&nbsp;]|<[^>]*>)*(?:\\}|&#125;|&rcub;){1,2}`, 'gi');
                    content = content.replace(textRegex, () => safeVal);
                });

                return { content, title };
            }

            async function generatePreviewContent() {
                if (!agreementSelect || !agreementSelect.value) {
                    window.showErrorModal("You have not selected an agreement template yet. Choose one, then click Preview Template again.", "No template selected");
                    return null;
                }

                const selectedTemplateId = String(agreementSelect.value);
                const templateData = allTemplates[selectedTemplateId];
                if (!templateData || !templateData.content || templateData.content.trim() === '') {
                    window.showErrorModal("The selected template has no content. Choose another template or add content to it in Settings.");
                    return null;
                }

                const form = agreementSelect.closest('form');
                if (!form) {
                    throw new Error('Unable to find the lease form.');
                }

                const formData = new FormData(form);
                const leaseType = document.getElementById('lease_selection')?.value || '';
                const assetSelect = document.getElementById(`${leaseType}_select_input`);
                const assetId = assetSelect?.value || '';
                const assetData = leaseType === 'property'
                    ? allProperties[assetId]
                    : leaseType === 'unit'
                        ? allUnits[assetId]
                        : allRooms[assetId];

                formData.set('template_id', selectedTemplateId);
                formData.set('category', 'agreement');
                formData.set('owner_id', assetData?.owner_id || '');

                const response = await fetch('{{ route('admin.leases.preview-template') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: formData
                });

                if (!response.ok) {
                    const error = await response.json().catch(() => ({}));
                    throw new Error(error.message || `The preview could not be generated (error ${response.status}). Please try again.`);
                }

                const rendered = await response.json();
                return {
                    content: rendered.content,
                    title: rendered.title
                };
            }

            previewBtn.addEventListener('click', async function(e) {
                e.preventDefault();
                e.stopPropagation(); 

                const spinner = previewBtn.querySelector('.preview-loading-spinner');
                previewBtn.disabled = true;
                previewBtn.classList.add('opacity-60', 'cursor-wait');
                spinner?.classList.remove('hidden');

                try {
                    const result = await generatePreviewContent();
                    if (result) {
                        const modal = document.getElementById('preview-modal');
                        const modalContent = document.getElementById('modal-content');
                        const modalTitle = document.getElementById('modal-title');
                        
                       if (modalTitle) modalTitle.innerText = "Preview: " + result.title;
                        
                        if (modalContent) {
                            modalContent.innerHTML = result.content;
                        }
                        
                        if (modal) {
                            modal.classList.remove('hidden');
                            modal.style.display = 'block'; 
                        }

                        document.body.style.overflow = 'hidden';
                        
                        window.dispatchEvent(new CustomEvent('open-preview-modal', {
                            detail: { title: result.title, content: result.content }
                        }));
                    }
                } catch (error) {
                    console.error("🚨 Preview Error: ", error);
                    window.showErrorModal(error.message, "Unable to preview the template");
                } finally {
                    spinner?.classList.add('hidden');
                    previewBtn.disabled = false;
                    previewBtn.classList.remove('opacity-60', 'cursor-wait');
                }
            });
        });

        const currentUserId = @js(function_exists('get_effective_user') ? get_effective_user()->id : null);
        console.log("Current User ID for template filtering:", currentUserId);
        // Use of Premises (Settings > Lease > Agreement Fields): does the chosen place use it?
        // Templates that print it are offered, and its field shown, only for such places.
        // Agreement Template chosen in that setting: picked for matching places when nothing is chosen yet.
        const premisesDefaultTemplateId = @js($premisesDefaultTemplateId);
        window.leasePlaceUsesPremises = function () {
            const leaseId = document.getElementById('lease_id')?.value || '';
            if (leaseId) return !!window.leasePreviewData?.[leaseId]?.premises_use;
            const type = document.getElementById('lease_selection')?.value || '';
            const placeId = type ? (document.getElementById(type + '_select_input')?.value || '') : '';
            if (type === 'unit') return !!allUnits[placeId]?.premises_use;
            if (type === 'room') return !!allRooms[placeId]?.premises_use;
            return false;
        };

        function filterTemplates(overrideOwnerId = null) {
            console.log("filterTemplates function executed.");
            let ownerId = overrideOwnerId; // Use passed-in ownerId if available

            // 1. If no override ownerId was passed, check if an existing lease is selected
            if (!ownerId) {
                const leaseId = document.getElementById('lease_id')?.value;
                if (leaseId && allLeases[leaseId]) {
                    ownerId = allLeases[leaseId].owner_id || null;
                }
            }

            // 2. If still no ownerId, check property type selection
            if (!ownerId) {
                const typeEl = document.getElementById('lease_selection');
                if (typeEl && typeEl.value) {
                    const leaseType = typeEl.value; // 'property', 'unit', or 'room'
                    const activeSelectInput = document.getElementById(leaseType + '_select_input');
                    
                    if (activeSelectInput && activeSelectInput.value) {
                        const targetId = activeSelectInput.value;

                        // Look up owner_id directly from the preloaded JS data objects
                        if (leaseType === 'property' && allProperties[targetId]) {
                            ownerId = allProperties[targetId].owner_id;
                        } else if (leaseType === 'unit' && allUnits[targetId]) {
                            ownerId = allUnits[targetId].owner_id;
                        } else if (leaseType === 'room' && allRooms[targetId]) {
                            ownerId = allRooms[targetId].owner_id;
                        }
                    }
                }
            }

            const agreement = agreementSelectData();
            if (!agreement || !agreementOptionsReady) return;

            // Rebuild from the full list each time, so changing the place brings back that owner's templates.
            const placeUsesPremises = window.leasePlaceUsesPremises();
            agreement.options = agreementOptions.filter(option => {
                const templateUserId = allTemplates[option.value]?.user_id;
                if (allTemplates[option.value]?.uses_premises && !placeUsesPremises) return false;
                return (ownerId && String(templateUserId) === String(ownerId))
                    || (currentUserId && String(templateUserId) === String(currentUserId));
            });

            let selected = String(agreement.selectedValues[0] || '');
            if (selected && !agreement.options.some(option => option.value === selected)) {
                agreement.selectedValues = [];
                selected = '';
            }
            if (!selected && placeUsesPremises && premisesDefaultTemplateId
                && agreement.options.some(option => option.value === String(premisesDefaultTemplateId))) {
                agreement.selectedValues = [String(premisesDefaultTemplateId)];
            }
        }

        /** Alpine state of the Agreements Template shared select (document_id). */
        function agreementSelectData() {
            const root = document.getElementById('document_id')?.closest('[x-data]');
            return root && window.Alpine ? window.Alpine.$data(root) : null;
        }

        // Every template the page loaded, in the server's order. filterTemplates() picks from this list.
        let agreementOptions = [];
        let agreementOptionsReady = false;
        function initAgreementOptions() {
            if (agreementOptionsReady) return;
            const agreement = agreementSelectData();
            if (!agreement) return;
            agreementOptions = [...agreement.options];
            agreementOptionsReady = true;
            filterTemplates();
        }
        document.addEventListener('alpine:initialized', initAgreementOptions);
        document.addEventListener('DOMContentLoaded', () => setTimeout(initAgreementOptions));

        function handleLeaseChange(eventOrId) {
            let leaseId = null;

            // 1. Safely extract value whether it's an Alpine event, custom detail object, or direct string/number ID
            if (eventOrId !== undefined && eventOrId !== null) {
                if (typeof eventOrId === 'object') {
                    leaseId = eventOrId.detail?.value || eventOrId.target?.value || eventOrId.value || null;
                } else {
                    leaseId = eventOrId;
                }
            }

            // 2. Fallback: Read straight from the DOM element if still not found
            if (!leaseId) {
                const leaseSelectInput = document.getElementById('lease_id');
                if (leaseSelectInput) {
                    leaseId = leaseSelectInput.value;
                }
            }

            if (!leaseId || !allLeases || !allLeases[leaseId]) {
                return; // Exit silently if no valid lease is selected yet
            }

            const selectedLease = allLeases[leaseId];

            // 🌟 Console log the full lease details object
            console.log("📄 Selected Lease Details:", selectedLease);

            // 3. Handle Start Date calculation
            if (selectedLease.end_date) {
                const endDate = new Date(selectedLease.end_date);
                endDate.setDate(endDate.getDate() + 1);
                const nextDayStr = endDate.toISOString().split('T')[0];

                const startInput = document.querySelector('#start-date');
                if (startInput) {
                    startInput.value = nextDayStr;
                    if (startInput._flatpickr) {
                        startInput._flatpickr.setDate(nextDayStr, true);
                    }
                }
            }

            // 4. Extract owner ID from the backend-computed property
            const ownerId = selectedLease.owner_id || null;

            const leaseSelect = document.getElementById('lease_id');
            if (leaseSelect && ownerId) {
                const currentOption = leaseSelect.options ? leaseSelect.options[leaseSelect.selectedIndex] : null;
                if (currentOption) {
                    currentOption.setAttribute('data-owner-id', ownerId);
                }
            }

            // 5. The selected lease's template is applied after filterTemplates() below (step 6).
            const docId = selectedLease.document_id || selectedLease.agreement_id || selectedLease.template_id;

            // 7. Fill "Previous Deposits & Charges" for the selected lease.
            window.dispatchEvent(new CustomEvent('lease-bring-forward', { detail: { leaseId: String(leaseId) } }));

            // 6. Narrow the templates to this owner, then select the lease's own template when it is in the list
            filterTemplates(ownerId);
            const agreement = agreementSelectData();
            if (docId && agreement && agreement.options.some(option => option.value === String(docId))) {
                agreement.selectedValues = [String(docId)];
            }
        }
    </script>
@endpush
</x-app-layout>
