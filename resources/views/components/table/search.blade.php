@props([
    'isAdvanceSearch' => false,
    'async' => false,
    'compact' => false,
    'withDate' => false,
    'showTenantField' => false,
    'showLeaseableNameField' => false,
    'showOwnerField' => false,
    'showleaseableField' => false,
    // Road (Jalan) number filter; shown only when the account turns road numbers on.
    'showRoadField' => false,
    'showStatusField' => false,
    'statusOptions' => null,
    'showStampingStatusField' => false,
    // Lease refund stage filter (latest refund of the lease).
    'showRefundStatusField' => false,
    'showPendingRenewalField' => false,
    'showChargeField' => false,
    'tenants' => [],
    'properties' => [],
    'customFilterDefaults' => [],
    'showUtilityFilters' => false,
    // Extra advanced selects: ['field' => ['Label', ['' => 'All', 'value' => 'Label']]]; pair each with customFilterDefaults.
    'selectFilters' => [],
])

<div x-data="{ 
        advancedOpen: false,
        loading: false,
        search: @js((string) request('search', '')),
        leaseable_name: '{{ request('leaseable_name') }}',
        leaseable: '{{ request('leaseable') }}',
        road_no: @js((string) request('road_no', '')),
        owner: '{{ request('owner') }}',
        tenant: '{{ request('tenant') }}',
        start_date: '{{ request('start_date') }}',
        end_date: '{{ request('end_date') }}',
        min_amount: '{{ request('min_amount') }}',
        max_amount: '{{ request('max_amount') }}',
        status: '{{ request('status') }}',
        pending_renewal: '{{ request('pending_renewal') }}',
        stampingStatus: '{{ request('stampingStatus') }}',
        refund_status: @js((string) request('refund_status', '')),
        customFilters: @js(array_replace($customFilterDefaults, request()->only(array_keys($customFilterDefaults)))),

        resetFilters() {
            this.leaseable_name = '';
            this.leaseable = '';
            this.road_no = '';
            this.owner = '';
            this.tenant = '';
            this.start_date = '';
            this.end_date = '';
            this.min_amount = '';
            this.max_amount = '';
            this.status = '';
            this.pending_renewal = '';
            this.stampingStatus = '';
            this.refund_status = '';
            this.customFilters = @js($customFilterDefaults);
            this.$refs.searchRoot.querySelectorAll('[data-custom-filter-date]').forEach(input => input._flatpickr?.clear());

            // Directly clear Flatpickr instances using their IDs
            const startInput = document.getElementById('start-date');
            if (startInput && startInput._flatpickr) {
                startInput._flatpickr.clear();
            }

            const endInput = document.getElementById('end-date');
            if (endInput && endInput._flatpickr) {
                endInput._flatpickr.clear();
            }
        }
    }" x-ref="searchRoot" class="relative w-full">
    <!-- Main Search Bar Row[cite: 2] -->
    <div class="flex items-center justify-between gap-3 w-full">
        <!-- Search Input & Submit Button Group[cite: 2] -->
        <div class="flex items-center w-full {{ $compact ? 'min-w-0' : 'sm:w-[460px]' }}">
            <!-- Search Input with Icon[cite: 2] -->
            <div class="relative flex-1">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400 z-20">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                <input 
                    type="text" 
                    name="search" 
                    x-model="search" 
                    placeholder="{{ $attributes->get('placeholder', 'Search...') }}"
                    @keydown.enter.prevent="
                        loading = true; 
                        const form = $el.closest('form');
                        {{ $async ? 'form.requestSubmit(); loading = false;' : 'form.submit();' }}
                    "
                    class="w-full h-10 pl-9 pr-8 text-sm border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-l-xl rounded-r-none shadow-sm focus:z-10 relative"
                >

                <!-- Clear "X" Button[cite: 2] -->
                <button 
                    type="button"
                    x-show="search.length > 0"
                    @click="
                        search = ''; 
                        $el.previousElementSibling.value = '';
                        loading = true; 
                        $nextTick(() => {
                            const form = $el.closest('form');
                            {{ $async ? 'form.requestSubmit(); loading = false;' : 'form.submit();' }}
                        });
                    "
                    class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-gray-400 hover:text-gray-600 z-20 cursor-pointer"
                    style="display: none;"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>

            <!-- Search Button[cite: 2] -->
            <x-form.primary-button 
                type="button"
                loading="loading"
                @click="
                    loading = true; 
                    const form = $el.closest('form');
                    {{ $async ? 'form.requestSubmit(); loading = false;' : '$nextTick(() => requestAnimationFrame(() => requestAnimationFrame(() => form.submit())));' }}
                "
                class="!rounded-l-none !rounded-r-xl shadow-sm focus:z-10 relative h-10 px-5 !py-0 flex items-center justify-center whitespace-nowrap"
            >
                Search
            </x-form.primary-button>
        </div>
        
        <!-- Advanced Search Filter Button[cite: 2] -->
        @if($isAdvanceSearch)
            <button 
                type="button" 
                @click="advancedOpen = !advancedOpen" 
                class="inline-flex items-center h-10 px-4 bg-white border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 shadow-sm transition-all whitespace-nowrap"
            >
                <svg class="w-4 h-4 mr-1.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                </svg>
                Filters
                <!-- Animated Arrow Icon[cite: 2] -->
                <svg 
                    class="w-3.5 h-3.5 ml-1.5 text-gray-500 transition-transform duration-200" 
                    :class="advancedOpen ? 'rotate-180' : ''" 
                    fill="none" 
                    stroke="currentColor" 
                    viewBox="0 0 24 24"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>
        @endif
    </div>

    <!-- Advanced Filter Floating Dropdown Panel with Animation -->
    @if($isAdvanceSearch)
        <div 
            x-data="{ loading: false }"
            x-show="advancedOpen" 
            x-cloak 
            @click.away="if (! $event.target.closest('.flatpickr-calendar')) { advancedOpen = false; }"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-1 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 translate-y-1 scale-95"
            class="absolute right-0 mt-2 p-6 bg-white rounded-2xl border border-gray-200 shadow-2xl z-50 w-[800px] max-w-[95vw]"
        >
            <!-- Form Header[cite: 2] -->
            <div class="flex items-center justify-between pb-4 mb-4 border-b border-gray-100">
                <h3 class="text-sm font-bold text-gray-800 uppercase tracking-wider">Advanced Filters</h3>
            </div>

            <!-- Scrollable Body Container with Max Height -->
            <div class="max-h-[60vh] overflow-y-auto pr-2">
                <!-- Form Body Grid (4 Columns) -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    @if($showUtilityFilters)
                        <div class="sm:col-span-3">
                            <div class="space-y-5">
                                <p class="text-sm text-gray-500">Fill in any combination. Results must match every filled field. Reading filters use the latest record shown in the table.</p>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                    @foreach([
                                        'utility_property' => ['Property', 'e.g. Property 1'],
                                        'utility_unit' => ['Unit', 'e.g. A-01'],
                                        'utility_room' => ['Room', 'e.g. R1'],
                                        'utility_tenant' => ['Current tenant', 'Tenant name'],
                                        'utility_label' => ['Service label', 'Service name'],
                                        'utility_account' => ['Account number', 'Supplier account'],
                                        'utility_meter' => ['Meter number', 'Physical meter number'],
                                        'utility_parent' => ['Parent service', 'Parent service label'],
                                    ] as $name => [$label, $placeholder])
                                        <div>
                                            <x-form.input-label :for="$name" :value="$label" class="mb-1.5" />
                                            <x-form.text-input :id="$name" :name="$name" x-model="customFilters.{{ $name }}" :placeholder="$placeholder" :value="request($name)" maxlength="255" />
                                        </div>
                                    @endforeach
                                    @foreach([
                                        'utility_location_type' => ['Location level', ['' => 'All levels', 'property' => 'Property', 'unit' => 'Unit', 'room' => 'Room']],
                                        'utility_status' => ['Service status', ['' => 'All statuses', 'unconfirmed' => 'Unconfirmed', 'active' => 'Active', 'inactive' => 'Inactive']],
                                        'utility_method' => ['Billing method', ['' => 'All methods', 'metered' => 'Metered', 'fixed' => 'Fixed', 'shared' => 'Shared']],
                                        'utility_readings' => ['Reading history', ['' => 'All services', 'recorded' => 'Has reading record', 'missing' => 'No reading record']],
                                    ] as $name => [$label, $options])
                                        <div>
                                            <x-form.input-label :for="$name" :value="$label" class="mb-1.5" />
                                            <x-form.input-select :id="$name" :name="$name" x-model="customFilters.{{ $name }}" :options="$options" :value="request($name)" :placeholder="reset($options)" />
                                        </div>
                                    @endforeach
                                </div>
                                <div class="border-t border-gray-100 pt-4">
                                    <p class="mb-3 text-sm font-semibold text-gray-700">Readings and charges</p>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        @foreach(['previous' => 'Previous reading', 'current' => 'Current reading', 'usage' => 'Usage', 'amount' => 'Amount (RM)'] as $field => $label)
                                            <div>
                                                <x-form.input-label :for="'utility_'.$field.'_min'" :value="$label" class="mb-1.5" />
                                                <div class="grid grid-cols-2 gap-2">
                                                    @foreach(['min' => 'Minimum', 'max' => 'Maximum'] as $bound => $placeholder)
                                                        @php($name = 'utility_'.$field.'_'.$bound)
                                                        <x-form.text-input :id="$name" :name="$name" type="number" :step="$field === 'amount' ? '0.01' : '0.001'" x-model="customFilters.{{ $name }}" :placeholder="$placeholder" :aria-label="$label.' '.$placeholder" :value="request($name)" />
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="border-t border-gray-100 pt-4">
                                    <p class="mb-3 text-sm font-semibold text-gray-700">Record dates</p>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        @foreach(['recorded' => 'Recorded', 'updated' => 'Updated'] as $field => $label)
                                            @foreach(['from' => 'from', 'to' => 'to'] as $bound => $suffix)
                                                @php($name = 'utility_'.$field.'_'.$bound)
                                                <div>
                                                    <x-form.input-label :for="$name" :value="$label.' '.$suffix" class="mb-1.5" />
                                                    <x-form.date-input :id="$name" :name="$name" x-model="customFilters.{{ $name }}" :value="request($name)" data-custom-filter-date />
                                                </div>
                                            @endforeach
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif
                    @foreach($selectFilters as $name => [$label, $options])
                        <div>
                            <x-form.input-label :for="$name" :value="$label" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.input-select :id="$name" :name="$name" x-model="customFilters.{{ $name }}" :options="$options" :value="request($name)" :placeholder="reset($options)" />
                        </div>
                    @endforeach

                    <!-- Status Field[cite: 2] -->
                    @if($showLeaseableNameField)
                        <div>
                            <x-form.input-label value="Leaseable Name" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.input-select
                                name="leaseable_name"
                                id="leaseable-name"
                                x-model="leaseable_name"
                                value="{{ request('leaseable_name') }}"
                                :options="[
                                    'R' => 'Room',
                                    'U' => 'Unit',
                                    'P' => 'Property',
                                ]"
                            />
                        </div>
                    @endif

                    <!-- Property Field[cite: 2] -->
                    @if($showleaseableField)
                        <div>
                            <x-form.input-label value="Property / Unit / Room" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.text-input 
                                type="text" 
                                name="leaseable"
                                x-model="leaseable"
                                placeholder="Search property / unit / room name..." 
                                class="w-full text-sm h-10" 
                            />
                        </div>
                    @endif

                    @if($showRoadField && app(\App\Services\LeasableDisplayService::class)->showsRoadNumbers())
                        <div>
                            <x-form.input-label for="road-no-filter" value="Jalan" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.text-input
                                type="text"
                                id="road-no-filter"
                                name="road_no"
                                x-model="road_no"
                                maxlength="20"
                                placeholder="Road number, e.g. 10"
                                class="w-full text-sm h-10"
                            />
                        </div>
                    @endif

                    <!-- Owner Field[cite: 2] -->
                    @if($showOwnerField)
                        <div>
                            <x-form.input-label value="Owner" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.text-input 
                                type="text" 
                                name="owner"
                                x-model="owner"
                                placeholder="Search owner name..." 
                                class="w-full text-sm h-10" 
                            />
                        </div>
                    @endif

                    <!-- Tenant Field[cite: 2] -->
                    @if($showTenantField)
                        <div>
                            <x-form.input-label value="Tenant" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.text-input 
                                type="text" 
                                name="tenant" 
                                x-model="tenant"
                                placeholder="Search tenant name..." 
                                class="w-full text-sm h-10" 
                            />
                        </div>
                    @endif
                    
                    <!-- Duration / Date Range[cite: 2] -->
                    @if($withDate)
                        <div class="sm:col-span-2">
                            <x-form.input-label value="Lease Duration" class="mb-1.5 text-sm font-bold uppercase text-gray-700" />
                            <div class="grid grid-cols-1 sm:grid-cols-[1fr,auto,1fr] gap-2 items-center">
                                <div>
                                    <x-form.date-input 
                                        id="start-date" 
                                        name="start_date" 
                                        x-model="start_date"
                                        value="{{ request('start_date') }}"
                                    />
                                    <x-form.input-error :messages="$errors->get('start_date')" class="mt-1" />
                                </div>
                                <span class="text-sm font-medium text-gray-400 text-center">to</span>
                                <div>
                                    <x-form.date-input 
                                        id="end-date" 
                                        name="end_date" 
                                        x-model="end_date"
                                        value="{{ request('end_date') }}"
                                    />
                                    <x-form.input-error :messages="$errors->get('end_date')" class="mt-1" />
                                </div>
                            </div>
                        </div>
                    @endif

                    <!-- Status Field[cite: 2] -->
                    @if($showStatusField)
                        <div>
                            <x-form.input-label value="Status" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.input-select
                                name="status"
                                id="lease-status"
                                x-model="status"
                                value="{{ request('status') }}"
                                :options="$statusOptions ?? [
                                    'N' => 'New',
                                    'R' => 'Renew',
                                    'E' => 'End',
                                    'C' => 'Check Out',
                                ]"
                            />
                        </div>
                    @endif

                    @if($showPendingRenewalField)
                        <div>
                            <x-form.input-label value="Pending Renewal" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.input-select
                                name="pending_renewal"
                                id="pending_renewal"
                                x-model="pending_renewal"
                                value="{{ request('pending_renewal') }}"
                                :options="[
                                    'T' => 'True',
                                    'F' => 'False',
                                ]"
                            />
                        </div>
                    @endif

                    <!-- Amount Range Field[cite: 2] -->
                    @if($showChargeField)
                        <div class="sm:col-span-2">
                            <x-form.input-label value="Charges (RM)" class="mb-1.5 text-sm font-bold uppercase text-gray-700" />
                            <div class="grid grid-cols-1 sm:grid-cols-[1fr,auto,1fr] gap-2 items-center">
                                <div>
                                    <x-form.text-input 
                                        oninput="this.value = this.value.replace(/[^0-9]/g, '')" 
                                        inputmode="numeric"
                                        @wheel="$event.preventDefault()"
                                        name="min_amount"
                                        x-model="min_amount"
                                        placeholder="Min (e.g. 0.00)" 
                                        class="w-full text-sm h-[38px]" 
                                    />
                                    <x-form.input-error :messages="$errors->get('min_amount')" class="mt-1" />
                                </div>
                                <span class="text-sm font-medium text-gray-400 text-center">to</span>
                                <div>
                                    <x-form.text-input 
                                        oninput="this.value = this.value.replace(/[^0-9]/g, '')" 
                                        inputmode="numeric"
                                        @wheel="$event.preventDefault()"
                                        name="max_amount"
                                        x-model="max_amount"
                                        placeholder="Max (e.g. 1000.00)" 
                                        class="w-full text-sm h-[38px]" 
                                    />
                                    <x-form.input-error :messages="$errors->get('max_amount')" class="mt-1" />
                                </div>
                            </div>
                        </div>
                    @endif

                    @if($showRefundStatusField)
                        <div>
                            <x-form.input-label value="Refund Status" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.input-select
                                name="refund_status"
                                id="refund-status"
                                x-model="refund_status"
                                value="{{ request('refund_status') }}"
                                :options="[
                                    'not_started' => 'Not Started',
                                    'draft' => 'Draft',
                                    'pending' => 'Pending Approve',
                                    'approved' => 'Approved, Awaiting Payment',
                                    'processing' => 'Processing Payment',
                                    'paid' => 'Refunded',
                                    'rejected' => 'Rejected',
                                    'cancelled' => 'Cancelled',
                                ]"
                            />
                        </div>
                    @endif

                    <!-- Stamping Status[cite: 2] -->
                    @if($showStampingStatusField)
                        <div>
                            <x-form.input-label value="Stamping Status" class="mb-1.5 text-sm font-bold uppercase" />
                            <x-form.input-select
                                name="stampingStatus"
                                id="stamping-status"
                                x-model="stampingStatus"
                                value="{{ request('stampingStatus') }}"
                                :options="[
                                    'S' => 'Stamped',
                                    'P' => 'Pending Stamping',
                                    'N' => 'No Need Stamping',
                                ]"
                            />
                        </div>
                    @endif
                </div>
            </div>

            <!-- Form Footer Actions[cite: 2] -->
            <div class="flex items-center justify-end gap-2 pt-4 mt-5 border-t border-gray-100">
                <button 
                    type="button" 
                    @click="resetFilters()" 
                    class="px-4 py-2 text-sm font-semibold text-gray-600 hover:text-gray-800 transition-colors cursor-pointer"
                >
                    Reset
                </button>
                <x-form.primary-button 
                    type="submit" 
                    loading="loading"
                    @click="document.activeElement?.blur()"
                    class="h-9 px-4 text-sm !py-0 flex items-center justify-center"
                >
                    Apply Filters
                </x-form.primary-button>
            </div>
        </div>
    @endif
</div>
