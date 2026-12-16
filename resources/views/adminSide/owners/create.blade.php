<x-app-layout>
    <div class="py-12 bg-gray-50 min-h-screen">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            
            <div class="mb-6">
                <a href="{{ route('admin.owners.index') }}" class="text-indigo-600 hover:text-indigo-900 text-sm font-medium flex items-center transition-colors">
                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                    Back to List
                </a>
                <h1 class="text-2xl font-bold text-slate-900 mt-2">Create New Owner</h1>
            </div>

            <x-form.form method="POST" action="{{ route('admin.owners.store') }}" enctype="multipart/form-data">
                <div class="rounded-t-xl border border-b-0 border-gray-100 bg-white p-8 shadow-sm">
                    
                    <div class="space-y-6">
                        {{-- Full Name --}}
                        <div>
                            <x-form.input-label value="Full Name" :required="true" class="mb-1" />
                            <x-form.text-input 
                                name="name" 
                                id="name" 
                                value="{{ old('name') }}" 
                                class="w-full"
                                required 
                            />
                            <x-form.input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>

                        {{-- Email --}}
                        <div class="bg-gray-50 p-4 rounded-lg border border-gray-200">
                            <div class="flex items-center justify-between mb-2">
                                <x-form.input-label value="Email Address" :required="true" class="mb-0" />
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="random_email" id="random_email" @checked(old('random_email')) class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                                    <span class="ml-2 text-xs font-medium text-indigo-600 uppercase tracking-wider">Generate Random</span>
                                </label>
                            </div>
                            <x-form.text-input 
                                type="email" 
                                name="email" 
                                id="email_input" 
                                value="{{ old('email') }}" 
                                class="w-full transition-all" 
                            />
                            <p id="helper_text" class="mt-2 text-xs text-gray-500 italic">If random is selected, a temporary password will also be generated.</p>
                            <x-form.input-error :messages="$errors->get('email')" class="mt-1" />
                            <x-hub.send-invite-checkbox class="mt-3" />
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 items-start">
                            <div class="min-w-0">
                                <x-form.input-label for="ic_number" value="IC Number" class="mb-1" />
                                <x-form.text-input
                                    name="ic_number"
                                    id="ic_number"
                                    :value="old('ic_number')"
                                    class="w-full"
                                    oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                    maxlength="12"
                                    inputmode="numeric"
                                    aria-describedby="ic_number_help"
                                />
                                <p id="ic_number_help" class="mt-2 text-xs text-gray-500">12 digits without spaces or dashes.</p>
                                <x-form.input-error :messages="$errors->get('ic_number')" class="mt-1" />
                            </div>

                            <div class="min-w-0">
                                <x-form.input-label for="phone" value="Primary Phone Number" class="mb-1" />
                                <x-form.text-input
                                    type="tel"
                                    name="phone"
                                    id="phone"
                                    :value="old('phone')"
                                    class="w-full"
                                    oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                    maxlength="20"
                                    inputmode="numeric"
                                    autocomplete="tel"
                                    aria-describedby="phone_help"
                                />
                                <p id="phone_help" class="mt-2 text-xs text-gray-500">Example: 0123456789</p>
                                <x-form.input-error :messages="$errors->get('phone')" class="mt-1" />
                            </div>

                            <div class="min-w-0">
                                <x-form.input-label for="gender" value="Gender" class="mb-1" />
                                <x-form.input-select
                                    name="gender"
                                    id="gender"
                                    :value="old('gender')"
                                    :options="['' => 'Not provided', 'Male' => 'Male', 'Female' => 'Female']"
                                    placeholder="Not provided"
                                    class="w-full"
                                />
                                <x-form.input-error :messages="$errors->get('gender')" class="mt-1" />
                            </div>
                        </div>

                        @include('adminSide.owners.partials.additional-phones')

                        {{-- Address Information Section --}}
                        <div class="pt-4 border-t border-gray-100">
                            <div class="space-y-4">
                                {{-- Street Address (1 Full Row) --}}
                                <div>
                                    <x-form.input-label for="owner_address" value="Owner Address" class="mb-1" />
                                    <textarea name="address" id="owner_address" rows="3"
                                            class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 shadow-sm">{{ old('address') }}</textarea>
                                    @error('address') <div class="text-red-500 text-xs mt-1">{{ $message }}</div> @enderror
                                </div>

                                {{-- Postcode, City & State (1 Row with 3 Columns) --}}
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    {{-- Postcode --}}
                                    <div>
                                        <x-form.input-label value="Postcode" class="mb-1" />
                                        <x-form.text-input 
                                            type="text" 
                                            name="postcode" 
                                            id="postcode" 
                                            value="{{ old('postcode') }}" 
                                            class="w-full"
                                            pattern="\d{5}" 
                                            maxlength="5" 
                                            inputmode="numeric"
                                            oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                        />
                                        <x-form.input-error :messages="$errors->get('postcode')" class="mt-1" />
                                    </div>

                                    {{-- City --}}
                                    <div>
                                        <x-form.input-label value="City" class="mb-1" />
                                        <x-form.text-input 
                                            name="city" 
                                            id="city" 
                                            value="{{ old('city') }}" 
                                            class="w-full" 
                                        />
                                        <x-form.input-error :messages="$errors->get('city')" class="mt-1" />
                                    </div>

                                    {{-- State (Country Dropdown) --}}
                                    <div>
                                        <x-form.input-label value="State" class="mb-1" />
                                        <x-form.input-select 
                                            name="state" 
                                            id="state"
                                            :options="$worldCountries"
                                            value="{{ old('state') }}"
                                            class="w-full"
                                        />
                                        <x-form.input-error :messages="$errors->get('state')" class="mt-1" />
                                    </div>
                                </div>
                            </div>
                        </div>

                        @include('adminSide.owners.partials.company-bank-fields')

                    </div>
                </div>
                <x-form.record-actions :cancel-url="route('admin.owners.index')" save-label="Save Owner" />
            </x-form.form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const randomCheckbox = document.getElementById('random_email');
            const emailInput = document.getElementById('email_input');

            randomCheckbox.addEventListener('change', function() {
                if (this.checked) {
                    emailInput.value = '';
                    emailInput.placeholder = 'System will auto-generate email...';
                    emailInput.readOnly = true;
                    emailInput.classList.add('bg-gray-100', 'cursor-not-allowed');
                } else {
                    emailInput.placeholder = 'example@mail.com';
                    emailInput.readOnly = false;
                    emailInput.classList.remove('bg-gray-100', 'cursor-not-allowed');
                }
            });
            randomCheckbox.dispatchEvent(new Event('change'));
        });
    </script>
</x-app-layout>
