<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />


    <form method="POST" action="{{ route('register') }}" x-data="{ loading: false }" @submit="loading = true">
        @csrf

        <!-- Role Selection -->
        @php
            $initialRole = old('role', $demoRole ?? '');
            $initialHasAgent = old('has_agent', ($demoRole ?? '') === 'owner' ? 'no' : '');
        @endphp
        <div x-data="{
            role: @js($initialRole),
            hasAgent: @js($initialHasAgent),
            get claiming() { return this.role === 'tenant' || (this.role === 'owner' && this.hasAgent === 'yes'); }
        }">
        <div>
            <x-form.input-label :value="__('I am a...')" />
            <div class="flex gap-4 mt-2">
                <label class="flex items-center">
                    <input type="radio" name="role" value="owner" x-model="role" @checked($initialRole === 'owner')
                        class="text-indigo-600 focus:ring-indigo-500" required>
                    <span class="ml-2 text-sm text-gray-600">Owner</span>
                </label>
                <label class="flex items-center">
                    <input type="radio" name="role" value="tenant" x-model="role" @checked($initialRole === 'tenant')
                        class="text-indigo-600 focus:ring-indigo-500">
                    <span class="ml-2 text-sm text-gray-600">Tenant</span>
                </label>
                <label class="flex items-center">
                    <input type="radio" name="role" value="agent" x-model="role" @checked($initialRole === 'agent')
                        class="text-indigo-600 focus:ring-indigo-500">
                    <span class="ml-2 text-sm text-gray-600">Agent</span>
                </label>
            </div>

            <p class="mt-2 text-sm text-gray-500">Owner: you manage your own properties or rentals. Agent: you manage properties or rentals for multiple owners.</p>

            <div x-show="role === 'owner'" x-cloak class="mt-4 p-4 bg-gray-50 rounded-lg border border-gray-100">
                <x-form.input-label :value="__('Do you have an agent managing for you?')" />
                <div class="flex gap-4 mt-2">
                    <label class="flex items-center">
                        <input type="radio" name="has_agent" value="yes" x-model="hasAgent" @checked($initialHasAgent === 'yes') :required="role === 'owner'">
                        <span class="ml-2 text-sm text-gray-600">Yes, I have an Agent</span>
                    </label>
                    <label class="flex items-center">
                        <input type="radio" name="has_agent" value="no" x-model="hasAgent" @checked($initialHasAgent === 'no') :required="role === 'owner'">
                        <span class="ml-2 text-sm text-gray-600">No, I manage by myself</span>
                    </label>
                </div>
            </div>
            
            <x-form.input-error :messages="$errors->get('role')" class="mt-2" />
            <x-form.input-error :messages="$errors->get('has_agent')" class="mt-2" />

            <div x-show="(role === 'owner' && hasAgent === 'no') || role === 'agent'" 
                x-transition 
                x-cloak
                class="mt-4 p-4 bg-indigo-50 rounded-lg border border-indigo-100">
                <x-form.input-label for="ref_code" :value="__('Reference Code')" />
                <x-form.text-input id="ref_code" class="block mt-1 w-full border-indigo-200" type="text" name="ref_code" :value="old('ref_code', $referenceCode ?? '')" maxlength="100" placeholder="e.g. ANYSIO-REF" />
                <p class="mt-1 text-xs text-indigo-600 italic">If you have a referral code from our partners, enter it here.</p>
                <x-form.input-error :messages="$errors->get('ref_code')" class="mt-2" />
            </div>

            <div x-show="claiming" x-cloak role="note" class="mt-4 p-4 bg-gray-50 rounded-lg border border-gray-100 text-sm text-gray-600">
                <p class="font-semibold text-gray-900">Ask for your invite link</p>
                <p class="mt-1">Your agent or owner has already added you. Ask them to send you your invite link (for example on WhatsApp). Open it, enter your email, and we will email you a link to set your password.</p>
            </div>
        </div>

        {{-- People with a record get an invite link from their agent or owner, so they do not sign up here. --}}
        <fieldset x-show="!claiming" :disabled="claiming">
        <!-- Name -->
        <div class="mt-4">
            <x-form.input-label for="name" :value="__('Name')" />
            <x-form.text-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required autocomplete="name" />
            <x-form.input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <!-- Email Address -->
        <div class="mt-4">
            <x-form.input-label for="email" :value="__('Email')" />
            <x-form.text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-form.input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-form.input-label for="password" :value="__('Password')" />
            <x-form.password-input id="password" class="block mt-1 w-full" name="password" required autocomplete="new-password" />
            <x-form.input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div class="mt-4">
            <x-form.input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-form.password-input id="password_confirmation" class="block mt-1 w-full" name="password_confirmation" required autocomplete="new-password" />
            <x-form.input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="mt-4" x-data="{ openTnc: false, activeTab: 'tos' }">
            <label for="terms" class="flex items-start">
                <div class="flex items-center h-5">
                    <input id="terms" name="terms" type="checkbox" required 
                        class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                </div>
                <div class="ml-3 text-sm text-gray-600">
                    I agree to the 
                    <button type="button" @click="openTnc = true; activeTab = 'tos'" class="text-indigo-600 hover:underline font-medium">Terms of Service</button>
                    and 
                    <button type="button" @click="openTnc = true; activeTab = 'privacy'" class="text-indigo-600 hover:underline font-medium">Privacy Policy</button>.
                </div>
            </label>
            <x-form.input-error :messages="$errors->get('terms')" class="mt-2" />

            <div x-show="openTnc" class="fixed inset-0 z-50 overflow-y-auto" x-cloak>
                <div class="flex items-center justify-center min-h-screen px-4">
                    <div class="fixed inset-0 bg-gray-500 opacity-75" @click="openTnc = false"></div>

                    <div class="bg-white rounded-xl overflow-hidden shadow-xl transform transition-all sm:max-w-2xl sm:w-full z-50">
                        <div class="flex border-b border-gray-100">
                            <button type="button" 
                                @click="activeTab = 'tos'"
                                :class="activeTab === 'tos' ? 'border-indigo-600 text-indigo-600 border-b-2' : 'text-gray-500 hover:text-gray-700'"
                                class="flex-1 py-4 text-sm font-bold tracking-wider transition">
                                Terms of Service
                            </button>
                            <button type="button" 
                                @click="activeTab = 'privacy'"
                                :class="activeTab === 'privacy' ? 'border-indigo-600 text-indigo-600 border-b-2' : 'text-gray-500 hover:text-gray-700'"
                                class="flex-1 py-4 text-sm font-bold tracking-wider transition">
                                Privacy Policy
                            </button>
                            <button @click="openTnc = false" class="px-4 text-gray-400 hover:text-gray-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                            </button>
                        </div>
                        
                        <div class="px-6 py-8 max-h-[60vh] overflow-y-auto bg-white">
                            <div class="prose prose-sm max-w-none font-serif text-slate-800 leading-relaxed">
                                
                                <div x-show="activeTab === 'tos'">
                                    @php
                                        $tos = \App\Models\DocumentTemplate::where('category', 'tos')->where('status', 'active')->latest()->first();
                                    @endphp
                                    @if($tos)
                                        <div class="prose prose-indigo max-w-none quill-content prose-p:mt-0 prose-headings:mt-0">
                                            {!! $tos->html_template !!}
                                        </div>
                                    @else
                                        <p class="italic text-gray-400">Terms of Service content is being updated...</p>
                                    @endif
                                </div>

                                <div x-show="activeTab === 'privacy'">
                                    @php
                                        $privacy = \App\Models\DocumentTemplate::where('category', 'privacy')->where('status', 'active')->latest()->first();
                                    @endphp
                                    @if($privacy)
                                        <div class="prose prose-indigo max-w-none quill-content"> {{-- 建议使用 Tailwind Typography 插件的 prose 类 --}}
                                            {!! $privacy->html_template !!}
                                        </div>
                                    @else
                                        <p class="italic text-gray-400">Privacy Policy content is being updated...</p>
                                    @endif
                                </div>

                            </div>
                        </div>

                        <div class="bg-gray-50 px-6 py-4 flex justify-between items-center">
                            <span class="text-xs text-gray-400 italic"></span>
                            <button type="button" @click="openTnc = false" 
                                    class="px-6 py-2 bg-indigo-600 text-white rounded-lg text-sm font-bold hover:bg-indigo-700 shadow-md">
                                CLOSE
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        </fieldset>

        <div class="flex items-center justify-end mt-4">
            <a class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500" href="{{ route('login') }}">
                {{ __('Already registered?') }}
            </a>

            <x-form.primary-button class="ms-4" loading="loading" x-show="!claiming">
                {{ __('Register') }}
            </x-form.primary-button>
        </div>
        </div>
    </form>
</x-guest-layout>
