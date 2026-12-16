<x-app-layout>
    <div class="bg-gray-50 min-h-screen p-6">
        <div class="max-w-3xl mx-auto">
            <div class="mb-6">
                <a href="{{ route('admin.tenants.index') }}" class="text-indigo-600 hover:text-indigo-900 text-sm font-medium flex items-center transition-colors">
                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                    Back to List
                </a>
                <h1 class="text-2xl font-bold text-slate-900 mt-2">Create Tenant</h1>
            </div>

            <x-form.form action="{{ route('admin.tenants.store') }}" method="POST" enctype="multipart/form-data">
                <div class="bg-white shadow-lg rounded-t-xl p-6">
                    @csrf

                    @if($errors->any())
                        <div role="alert" class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                            <p class="font-semibold">Please correct the following before saving:</p>
                            <ul class="mt-2 list-disc pl-5">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <!-- Tenant Details -->
                    <div class="mb-6 border-b border-gray-100 pb-6">
                        <h2 class="text-xl font-semibold text-slate-800 mb-4">Tenant Details</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Tenant Type Selection -->
                            <div>
                                <x-form.input-label for="tenant_type" value="Tenant Type" class="mb-1" />
                                <x-form.input-select name="tenant_type" id="tenant_type" :options="['' => 'Select Type', 'individual' => 'Individual', 'corporate' => 'Corporate']" :value="old('tenant_type', 'individual')" class="w-full shadow-sm" @change="toggleTenantType()" />
                                <x-form.input-error :messages="$errors->get('tenant_type')" class="mt-1" />
                            </div>

                            <!-- Name / Company Name -->
                            <div>
                                <x-form.input-label for="name" id="name_label" value="Full Name" :required="true" class="mb-1" />
                                <x-form.text-input name="name" id="name" value="{{ old('name') }}" class="w-full" required />
                                <x-form.input-error :messages="$errors->get('name')" class="mt-1" />
                            </div>

                            <!-- Email (Owners Style) -->
                            <div class="bg-gray-50 p-4 rounded-lg border border-gray-200 md:col-span-2">
                                <div class="flex items-center justify-between mb-2">
                                    <x-form.input-label value="Login Email Address" class="mb-0" />
                                    <label class="inline-flex items-center cursor-pointer">
                                        <input type="checkbox" name="random_email" id="random_email" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" value="1" {{ old('random_email') ? 'checked' : '' }}>
                                        <span class="ml-2 text-xs font-medium text-indigo-600 tracking-wider">Generate Random</span>
                                    </label>
                                </div>
                                <x-form.text-input type="email" name="email" id="email_input" value="{{ old('email') }}" placeholder="example@mail.com" class="block w-full transition-all" />
                                <p id="helper_text" class="mt-2 text-xs text-gray-500 italic">Click generate random if you do not know user email.</p>
                                <x-form.input-error :messages="$errors->get('email')" class="mt-1" />
                                <x-hub.send-invite-checkbox class="mt-3" />
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                        <!-- Phone (Shared by both) -->
                        <div>
                            <x-form.input-label for="phone" value="Tenant Phone" class="mb-1" />
                            <x-form.text-input name="phone" id="phone" value="{{ old('phone') }}" oninput="this.value = this.value.replace(/[^0-9]/g, '')" inputmode="numeric" maxlength="20" class="w-full" />
                            <p id="helper_text" class="mt-2 text-xs text-gray-500 italic">Example: 01xxxxxxxxx</p>
                            <x-form.input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>

                        <!-- ========================================== -->
                        <!-- CORPORATE FIELDS CONTAINER (Shown for Corporate) -->
                        <!-- ========================================== -->
                        <div id="corporate_fields_container" class="contents hidden">
                            <h2 class="md:col-span-2 text-xl font-semibold text-slate-800">Company Details</h2>
                            <div class="md:col-span-2">
                                <x-form.input-label for="company_name" value="Company Name" class="mb-1" />
                                <x-form.text-input type="text" name="company_name" id="company_name" value="{{ old('company_name') }}" class="w-full" />
                                <x-form.input-error :messages="$errors->get('company_name')" class="mt-1" />
                            </div>
                            <div class="">
                                <x-form.input-label for="ssm_old_number" value="SSM Old Number" class="mb-1" />
                                <x-form.text-input type="text" name="ssm_old_number" id="ssm_old_number" value="{{ old('ssm_old_number') }}" class="w-full" />
                                <x-form.input-error :messages="$errors->get('ssm_old_number')" class="mt-1" />
                            </div>
                            <div class="">
                                <x-form.input-label for="ssm_new_number" value="SSM New Number" class="mb-1" />
                                <x-form.text-input type="text" name="ssm_new_number" id="ssm_new_number" value="{{ old('ssm_new_number') }}" class="w-full" />
                                <x-form.input-error :messages="$errors->get('ssm_new_number')" class="mt-1" />
                            </div>
                            <div class="md:col-span-2">
                                <x-form.input-label for="company_address" value="Company Address" class="mb-1" />
                                <x-form.text-input type="text" name="company_address" id="company_address" value="{{ old('company_address') }}" class="w-full" />
                                <x-form.input-error :messages="$errors->get('company_address')" class="mt-1" />
                            </div>
                            <div class="">
                                <x-form.input-label for="company_phone" value="Company Phone" class="mb-1" />
                                <x-form.text-input type="text" name="company_phone" id="company_phone" value="{{ old('company_phone') }}" class="w-full" inputmode="numeric" maxlength="20" oninput="this.value = this.value.replace(/[^0-9]/g, '')" />
                                <x-form.input-error :messages="$errors->get('company_phone')" class="mt-1" />
                            </div>
                            <div class="">
                                <x-form.input-label for="company_email" value="Company Email" class="mb-1" />
                                <x-form.text-input type="email" name="company_email" id="company_email" value="{{ old('company_email') }}" class="w-full" />
                                <x-form.input-error :messages="$errors->get('company_email')" class="mt-1" />
                            </div>
                            <div class="md:col-span-2">
                                <x-form.input-label for="company_logo" value="Company Logo" class="mb-1" />
                                <x-form.file-input name="company_logo" id="company_logo" accept="image/jpeg,image/png,image/webp" class="w-full" />
                                <x-form.input-error :messages="$errors->get('company_logo')" class="mt-1" />
                            </div>
                    <!-- Corporate Certificate Upload Container (ssm_cert_path) -->
                    <div id="corporate_photo_container" class="md:col-span-2 hidden">
                        <x-form.input-label for="ssm_cert_path" value="SSM Certificate" class="mb-1" />
                        <x-form.file-input name="ssm_cert_path" id="ssm_cert_path" accept="image/jpeg,image/png,image/gif,application/pdf" onchange="previewImage(this, 'ssm_preview', 'ssm_preview_container')" class="w-full" />
                        <p class="mt-2 text-xs text-gray-500 italic">Upload image (JPEG, PNG, GIF) or PDF (Max: 2MB)</p>
                        <x-form.input-error :messages="$errors->get('ssm_cert_path')" class="mt-1" />
                        
                        <div id="ssm_preview_container" class="mt-3 hidden">
                            <img id="ssm_preview" src="#" alt="SSM Preview" class="h-40 w-40 object-cover rounded-lg border border-gray-200">
                        </div>
                    </div>
                        </div>

                        <!-- ========================================== -->
                        <!-- INDIVIDUAL FIELDS CONTAINER (Shown for Individual) -->
                        <!-- ========================================== -->
                        <div id="individual_fields_container" class="contents">
                            <!-- Identity Type Selection -->
                            <div>
                                <x-form.input-label value="Identity Document" class="mb-3" />
                                <div class="flex gap-4">
                                    <label class="inline-flex items-center cursor-pointer">
                                        <input type="radio" name="identity_type" value="ic" class="form-radio text-indigo-600" checked onchange="toggleIdentityInputs(false)">
                                        <span class="ml-2 text-gray-700">IC (Malaysian)</span>
                                    </label>
                                    <label class="inline-flex items-center cursor-pointer">
                                        <input type="radio" name="identity_type" value="passport" class="form-radio text-indigo-600" onchange="toggleIdentityInputs(false)">
                                        <span class="ml-2 text-gray-700">Passport (Non-Malaysian)</span>
                                    </label>
                                </div>
                            </div>

                            <!-- IC Number -->
                            <div id="ic_container">
                                <x-form.input-label for="ic_number" value="IC Number" class="mb-1" />
                                <x-form.text-input name="ic_number" id="ic_number" value="{{ old('ic_number') }}" oninput="this.value = this.value.replace(/[^0-9]/g, '')" maxlength="12" inputmode="numeric" class="w-full" />
                                <p id="helper_text" class="mt-2 text-xs text-gray-500 italic">Example: 0109xxxxxxxx</p>
                                <x-form.input-error :messages="$errors->get('ic_number')" class="mt-1" />
                            </div>

                            <!-- Passport -->
                            <div id="passport_container" class="hidden">
                                <x-form.input-label for="passport" value="Passport Number" class="mb-1" />
                                <x-form.text-input name="passport" id="passport" value="{{ old('passport') }}" class="w-full" />
                                <p id="helper_text" class="mt-2 text-xs text-gray-500 italic">Example: A12345678</p>
                                <x-form.input-error :messages="$errors->get('passport')" class="mt-1" />
                            </div>

                            <!-- Nationality -->
                            <div>
                                <x-form.input-label for="nationality" value="Nationality" class="mb-1" />
                                <x-form.text-input name="nationality" id="nationality" value="{{ old('nationality', 'MALAYSIAN') }}" class="w-full bg-gray-100" readonly />
                                <x-form.input-error :messages="$errors->get('nationality')" class="mt-1" />
                            </div>

                            <!-- Gender -->
                            <div>
                                <x-form.input-label for="gender" value="Gender" class="mb-1" />
                                <x-form.input-select name="gender" id="gender" :options="['' => '', 'Male' => 'Male', 'Female' => 'Female']" class="w-full shadow-sm" />
                                <x-form.input-error :messages="$errors->get('gender')" class="mt-1" />
                            </div>

                            <!-- Occupation -->
                            <div>
                                <x-form.input-label for="occupation" value="Occupation" class="mb-1" />
                                <x-form.text-input name="occupation" id="occupation" value="{{ old('occupation') }}" class="w-full" />
                                <x-form.input-error :messages="$errors->get('occupation')" class="mt-1" />
                            </div>

                            <!-- Address (used in agreements as tenant_address) -->
                            <div class="md:col-span-2">
                                <x-form.input-label for="address" value="Address" class="mb-1" />
                                <x-form.textarea name="address" id="address" rows="2" maxlength="500">{{ old('address') }}</x-form.textarea>
                                <x-form.input-error :messages="$errors->get('address')" class="mt-1" />
                            </div>
                        </div>
                    </div>

                    @canany(['super-admin', 'tenant.modify bank details'])
                    <!-- Bank Account -->
                    <div class="mb-6 border-b border-gray-100 pb-6">
                        <h2 class="text-xl font-semibold text-slate-800 mb-4">Bank Account</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-form.input-label for="bank_name" value="Bank Name" class="mb-1" />
                                <x-form.text-input name="bank_name" id="bank_name" value="{{ old('bank_name') }}" class="w-full" />
                                <x-form.input-error :messages="$errors->get('bank_name')" class="mt-1" />
                            </div>
                            <div>
                                <x-form.input-label for="bank_code" value="Bank Code" class="mb-1" />
                                <x-form.text-input name="bank_code" id="bank_code" value="{{ old('bank_code') }}" class="w-full" />
                                <x-form.input-error :messages="$errors->get('bank_code')" class="mt-1" />
                            </div>
                            <div>
                                <x-form.input-label for="account_holder_name" value="Account Holder Name" class="mb-1" />
                                <x-form.text-input name="account_holder_name" id="account_holder_name" value="{{ old('account_holder_name') }}" class="w-full" />
                                <x-form.input-error :messages="$errors->get('account_holder_name')" class="mt-1" />
                            </div>
                            <div>
                                <x-form.input-label for="account_number" value="Account Number" class="mb-1" />
                                <x-form.text-input name="account_number" id="account_number" value="{{ old('account_number') }}" class="w-full" autocomplete="off" inputmode="numeric" maxlength="50" oninput="this.value = this.value.replace(/[^0-9]/g, '')" />
                                <x-form.input-error :messages="$errors->get('account_number')" class="mt-1" />
                            </div>
                        </div>
                        <input type="hidden" name="is_default" value="1">
                    </div>
                    @endcanany

                    <!-- Emergency Contacts -->
                    <div class="mb-6 border-b border-gray-100 pb-6">
                        <div class="flex items-center justify-between mb-4">
                            <h2 class="text-xl font-semibold text-slate-800">Emergency Contacts</h2>
                            <button type="button" id="addContactBtn" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg shadow-sm transition duration-150 ease-in-out text-sm">
                                + Add Contact
                            </button>
                        </div>
                        
                        <div id="contactList" class="space-y-4"></div>
                    </div>

                    <!-- Individual Photo Upload Container (ic_photo_path) -->
                    <div id="individual_photo_container" class="mb-6">
                        <x-form.input-label for="ic_photo_path" id="photo_label" value="IC Photo" class="mb-1" />
                        <x-form.file-input name="ic_photo_path" id="ic_photo_path" accept="image/jpeg,image/png,image/gif,application/pdf" onchange="previewImage(this, 'ic_preview', 'ic_preview_container')" class="w-full" />
                        <p class="mt-2 text-xs text-gray-500 italic">Upload image (JPEG, PNG, GIF) or PDF (Max: 2MB)</p>
                        <x-form.input-error :messages="$errors->get('ic_photo_path')" class="mt-1" />
                        
                        <div id="ic_preview_container" class="mt-3 hidden">
                            <img id="ic_preview" src="#" alt="IC Preview" class="h-40 w-40 object-cover rounded-lg border border-gray-200">
                        </div>
                    </div>



                </div>
                <x-form.record-actions :cancel-url="route('admin.tenants.index')" save-label="Save Tenant" />
            </x-form.form>
        </div>
    </div>

    <script>
        // Tenant Type Toggle (Individual vs Corporate)
        function toggleTenantType() {
            const tenantTypeSelect = document.getElementById('tenant_type');
            const nameLabel = document.getElementById('name_label');
            const nameInput = document.getElementById('name');

            // Containers
            const individualContainer = document.getElementById('individual_fields_container');
            const corporateContainer = document.getElementById('corporate_fields_container');
            const individualPhotoContainer = document.getElementById('individual_photo_container');
            const corporatePhotoContainer = document.getElementById('corporate_photo_container');

            // Corporate Inputs
            const companyNameInput = document.getElementById('company_name');
            const ssmInput = document.getElementById('ssm_new_number');
            const companyAddressInput = document.getElementById('company_address');
            const ssmCertInput = document.getElementById('ssm_cert_path');

            // Individual Inputs
            const icInput = document.getElementById('ic_number');
            const passportInput = document.getElementById('passport');
            const genderInput = document.getElementById('gender');
            const occupationInput = document.getElementById('occupation');
            const icPhotoInput = document.getElementById('ic_photo_path');

            if (!tenantTypeSelect) return;

            if (tenantTypeSelect.value === 'corporate') {
                // Label & Placeholder
                if (nameLabel) nameLabel.innerText = 'Full Name';
                if (nameInput) nameInput.placeholder = '';

                // Show Corporate / Hide Individual containers
                if (corporateContainer) corporateContainer.classList.remove('hidden');
                if (individualContainer) individualContainer.classList.add('hidden');
                if (corporatePhotoContainer) corporatePhotoContainer.classList.remove('hidden');
                if (individualPhotoContainer) individualPhotoContainer.classList.add('hidden');

                // Set HTML5 required attributes
                if (companyNameInput) companyNameInput.required = false;
                if (ssmInput) ssmInput.required = false;
                if (companyAddressInput) companyAddressInput.required = false;
                if (ssmCertInput) ssmCertInput.required = false;

                if (icInput) icInput.required = false;
                if (passportInput) passportInput.required = false;
                if (genderInput) genderInput.required = false;
                if (occupationInput) occupationInput.required = false;
                if (icPhotoInput) icPhotoInput.required = false;

            } else {
                // Label & Placeholder
                if (nameLabel) nameLabel.innerText = 'Full Name';
                if (nameInput) nameInput.placeholder = '';

                // Show Individual / Hide Corporate containers
                if (corporateContainer) corporateContainer.classList.add('hidden');
                if (individualContainer) individualContainer.classList.remove('hidden');
                if (corporatePhotoContainer) corporatePhotoContainer.classList.add('hidden');
                if (individualPhotoContainer) individualPhotoContainer.classList.remove('hidden');

                // Set HTML5 required attributes
                if (companyNameInput) companyNameInput.required = false;
                if (ssmInput) ssmInput.required = false;
                if (companyAddressInput) companyAddressInput.required = false;
                if (ssmCertInput) ssmCertInput.required = false;

                if (genderInput) genderInput.required = false;
                if (occupationInput) occupationInput.required = false;
                if (icPhotoInput) icPhotoInput.required = false;

                toggleIdentityInputs(true);
            }
        }

        // Identity Type Toggle
        function toggleIdentityInputs(isInit = false) {
            if (document.getElementById('tenant_type')?.value === 'corporate') {
                ['ic_number', 'passport', 'nationality', 'gender', 'occupation'].forEach(id => {
                    const input = document.getElementById(id);
                    if (input) input.required = false;
                });
                return;
            }
            if (window.toggleIdentityInputs && window.toggleIdentityInputs !== toggleIdentityInputs) {
                window.toggleIdentityInputs(isInit);
                return;
            }

            const identityTypeElement = document.querySelector('input[name="identity_type"]:checked');
            if (!identityTypeElement) return;

            const identityType = identityTypeElement.value;
            const icContainer = document.getElementById('ic_container');
            const passportContainer = document.getElementById('passport_container');
            const nationalityInput = document.getElementById('nationality');
            const icNumberInput = document.getElementById('ic_number');
            const passportInput = document.getElementById('passport');
            const photoLabel = document.getElementById('photo_label');

            if (identityType === 'ic') {
                if (icContainer) icContainer.classList.remove('hidden');
                if (passportContainer) passportContainer.classList.add('hidden');
                if (nationalityInput) {
                    nationalityInput.value = 'MALAYSIAN';
                    nationalityInput.classList.add('bg-gray-100');
                    nationalityInput.readOnly = true;
                }
                if (icNumberInput) icNumberInput.required = false;
                if (passportInput) {
                    passportInput.required = false;
                    if (!isInit) passportInput.value = '';
                }
                if (photoLabel) photoLabel.innerText = 'IC Photo';
            } else {
                if (icContainer) icContainer.classList.add('hidden');
                if (passportContainer) passportContainer.classList.remove('hidden');
                if (nationalityInput) {
                    if (nationalityInput.value === 'MALAYSIAN') nationalityInput.value = '';
                    nationalityInput.classList.remove('bg-gray-100');
                    nationalityInput.readOnly = false;
                }
                if (icNumberInput) {
                    icNumberInput.required = false;
                    if (!isInit) icNumberInput.value = '';
                }
                if (passportInput) passportInput.required = false;
                if (photoLabel) photoLabel.innerText = 'Passport Photo';
            }
        }

        // Image Preview
        function previewImage(input, previewId, containerId) {
            const container = document.getElementById(containerId);
            const file = input.files?.[0];
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/gif', 'application/pdf'].includes(file.type) || file.size > 2048 * 1024) {
                input.value = '';
                alert('Please select a JPEG, PNG, GIF or PDF file up to 2 MB.');
                return;
            }
            if (container.dataset.objectUrl) URL.revokeObjectURL(container.dataset.objectUrl);
            const url = URL.createObjectURL(file);
            container.dataset.objectUrl = url;
            const preview = document.createElement(file.type === 'application/pdf' ? 'a' : 'img');
            preview.id = previewId;
            if (file.type === 'application/pdf') {
                preview.href = url;
                preview.target = '_blank';
                preview.rel = 'noopener';
                preview.textContent = 'Open PDF: ' + file.name;
            } else {
                preview.src = url;
                preview.alt = 'Identity document preview';
                preview.className = 'h-40 w-40 object-cover rounded-lg border border-gray-200';
            }
            container.replaceChildren(preview);
            container.classList.remove('hidden');
        }

        // Dynamic Emergency Contacts
        (function() {
            const list = document.getElementById('contactList');
            const addBtn = document.getElementById('addContactBtn');
            const oldContacts = @json(old('emergency_contacts', []));
            let idx = 0;

            function addRow(data = null) {
                const html = `
                    <div class="contact-row rounded-lg border border-gray-200 bg-gray-50 p-4">
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-xs font-semibold text-gray-500 tracking-wider"> NEW CONTACT</span>
                            <button type="button" class="remove-contact text-sm text-red-600 hover:text-red-800" onclick="this.closest('.contact-row').remove()">
                                Remove
                            </button>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-slate-700 mb-1">Name</label>
                                <input type="text" name="emergency_contacts[${idx}][name]" class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 shadow-sm" placeholder="Contact Name">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700 mb-1">Relationship</label>
                                <input type="text" name="emergency_contacts[${idx}][relationship]" class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 shadow-sm" placeholder="e.g. Spouse, Parent">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700 mb-1">Phone</label>
                                <input type="text" name="emergency_contacts[${idx}][phone]" oninput="this.value = this.value.replace(/[^0-9]/g, '')" inputmode="numeric" maxlength="20" class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 shadow-sm" placeholder="Phone Number">
                            </div>
                        </div>
                    </div>
                `;
                
                const wrap = document.createElement('div');
                wrap.innerHTML = html.trim();
                const row = wrap.firstElementChild;

                if (data) {
                    const nameInput = row.querySelector(`input[name="emergency_contacts[${idx}][name]"]`);
                    const relationshipInput = row.querySelector(`input[name="emergency_contacts[${idx}][relationship]"]`);
                    const phoneInput = row.querySelector(`input[name="emergency_contacts[${idx}][phone]"]`);
                    
                    if (nameInput) nameInput.value = data.name || '';
                    if (relationshipInput) relationshipInput.value = data.relationship || '';
                    if (phoneInput) phoneInput.value = data.phone || '';
                }

                const removeBtn = row.querySelector('.remove-contact');
                if (list.children.length === 0) {
                    removeBtn.style.display = 'none';
                }

                list.appendChild(row);
                idx++;
            }

            if (addBtn) {
                addBtn.addEventListener('click', () => addRow());
            }

            if (list) {
                list.innerHTML = '';
                const hasOldData = oldContacts && (
                    (Array.isArray(oldContacts) && oldContacts.length > 0) ||
                    (typeof oldContacts === 'object' && Object.keys(oldContacts).length > 0)
                );

                if (hasOldData) {
                    Object.values(oldContacts).forEach(c => addRow(c));
                } else {
                    addRow();
                }
            }
        })();

        // Run on page load to handle old() values or default selections
        document.addEventListener('DOMContentLoaded', () => {
            toggleTenantType();
            toggleIdentityInputs(true);
        });
    </script>
</x-app-layout>
