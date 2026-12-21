@props([
    'leases',
    'showLeaseable' => true,
    'showOwner' => true,
    'showTenant' => true,
    'showAction' => true,
])

<x-lease-preview-actions />

<div>
    @if($leases && $leases->count() > 0)
        @php
            (new \Illuminate\Database\Eloquent\Collection($leases->all()))
                ->loadMissing('latestRefund');
        @endphp
        <table class="w-full min-w-[1100px] divide-y divide-gray-200 text-left">
            <thead class="bg-gray-50">
                <tr>
                    @if($showLeaseable)
                    <x-table.th name="Property / Unit / Room" />
                    @endif
                    
                    @if($showOwner)
                        <x-table.th name="Owner" />
                    @endif

                    @if($showTenant)
                        <x-table.th name="Tenant" sortField="t" />
                    @endif
                    
                    <x-table.th name="Duration" sortField="d"/>
                    <x-table.th name="Charges"/>
                    <x-table.th name="Status" sortField="s"/>

                    @if($showAction)
                        @canany(['super-admin', 'leases.upload stamping', 'leases.view agreement', 'leases.cancel lease', 'leases.renew lease', 'leases.check out lease', 'leases.modify lease'])
                        <x-table.th name="Action" />
                        @endcanany
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white">
                @php app(\App\Services\LeasableDisplayService::class)->prime(collect($leases instanceof \Illuminate\Contracts\Pagination\Paginator ? $leases->items() : $leases)->pluck('leasable')); @endphp
                @foreach($leases as $lease)
                    @php
                        $status = strtolower((string) ($lease->status ?? ''));
                        $isCheckout = in_array($status, ['check out', 'refunded'], true);
                        $refundStatus = $lease->latestRefund?->status?->value ?? 'none';
                        $refundLabel = match ($refundStatus) {
                            'draft' => 'REFUND: DRAFT',
                            'pending' => 'REFUND: PENDING APPROVE',
                            'approved' => 'REFUND: APPROVED, AWAITING PAYMENT',
                            'processing' => 'REFUND: PROCESSING PAYMENT',
                            'paid' => 'REFUNDED',
                            'rejected' => 'REFUND: REJECTED',
                            'cancelled' => 'REFUND: CANCELLED',
                            default => $status === 'refunded' ? 'REFUNDED' : 'REFUND: NOT STARTED',
                        };
                        $badge = get_status_badge($lease->status ?? null);
                        $type = basename(str_replace('\\', '/', $lease->leasable_type));
                    @endphp
                    <tr class="hover:!bg-indigo-50 transition-colors cursor-pointer group duration-150"
                        @canany(['super-admin', 'leases.show'])
                        onclick="window.location='{{ route('admin.leases.show', $lease->id) }}'"
                        @endcanany>

                        {{-- Property / Unit / Room --}}
                        @if($showLeaseable)
                        <td class="px-6 py-4">
                            <div class="text-sm font-semibold text-slate-900">
                                
                                @if($type === 'Unit')
                                    <a href="{{ route('admin.units.show', $lease->leasable->id) }}" class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline">
                                        {{ $lease->leasable_name }}
                                    </a>
                                @elseif($type === 'Property')
                                    <a href="{{ route('admin.properties.show', $lease->leasable->id) }}" class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline">
                                        {{ $lease->leasable_name }}
                                    </a>
                                @elseif($type === 'Room')
                                    <a href="{{ route('admin.rooms.show', $lease->leasable->id) }}" class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline">
                                        {{ $lease->leasable_name }}
                                    </a>
                                @else
                                    {{ $type }}: {{ $lease->leasable_id }}
                                @endif
                            </div>
                            <div class="text-sm text-gray-400 italic">{{ $type }}</div>
                        </td>
                        @endif

                        {{-- Owner (Conditional) --}}
                        @if($showOwner)
                            <td class="px-6 py-4">
                                <div class="text-sm text-slate-900">
                                    @if($type === 'Property')
                                        @if($lease->leasable?->owner?->id)
                                            <a href="{{ route('admin.owners.show', $lease->leasable->owner->id) }}" class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline">
                                                {{ $lease->leasable->owner->name }}
                                            </a>
                                        @else
                                            <span class="text-gray-400 italic">No Owner Assigned</span>
                                        @endif
                                    @elseif($type === 'Unit')
                                        <a href="{{ route('admin.owners.show', $lease->leasable?->owner->owner->id) }}" class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline">
                                            {{ $lease->leasable?->owner->name }}
                                        </a>
                                    @elseif($type === 'Room')
                                        <a href="{{ route('admin.owners.show', $lease->leasable?->unit->owner->owner->id) }}" class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline">
                                            {{ $lease->leasable?->unit->owner->name }}
                                        </a>
                                    @else
                                        No Owner
                                    @endif
                                </div>
                            </td>
                        @endif

                        @if($showTenant)
                            {{-- Tenant --}}
                            <td class="px-6 py-4">
                                <div class="text-sm text-slate-900">
                                    <a href="{{ route('admin.tenants.show', $lease->tenant?->id) }}" class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline">
                                        {{ $lease->tenant?->user?->name ?? 'N/A' }}
                                    </a>
                                </div>   
                            </td>
                        @endif

                        {{-- Duration --}}
                        <td class="px-6 py-4">
                            <div class="text-sm text-slate-900">
                                {{ $lease->start_date_formatted }} to {{ $lease->end_date_formatted }}
                                @if ($lease->agreement_ended_at)
                                    <span class="text-sm text-gray-500 block">End Date:</span>
                                    <div class="text-sm text-slate-900">{{ $lease->agreement_ended_at_formatted }}</div>
                                @elseif ($lease->checked_out_at)
                                    <span class="text-sm text-gray-500 block">Check Out Date:</span>
                                    <div class="text-sm text-slate-900">{{ $lease->checked_out_at_formatted }}</div>
                                @endif
                            </div>
                        </td>

                        {{-- Charges --}}
                        <td class="px-6 py-4">
                            <div class="text-sm font-semibold text-indigo-600">
                                RM {{ number_format($lease->rent_price + $lease->charges->sum('amount') / 100, 2) }}
                            </div>
                            @if($lease->charges && $lease->charges->count() > 0)
                                <div class="space-y-0.5 border-t border-gray-100 pt-1 mt-1">
                                    @foreach($lease->charges as $charge)
                                        <div class="text-sm text-slate-600 flex justify-between gap-2">
                                            <span class="truncate" title="{{ $charge->description }}">{{ $charge->feeType?->name ?? 'Charge' }}:</span>
                                            <span class="text-sm text-slate-900 shrink-0">RM {{ number_format($charge->amount / 100, 2 ) }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </td>

                        {{-- Status --}}
                        <td class="px-6 py-4">
                            @php
                                $statusKey = $isCheckout ? 'Check Out' : ($lease->is_pending_renewal
                                    ? 'pending action' 
                                    : (in_array(strtolower($lease->status ?? ''), ['new', 'renew']) ? 'current' : ($lease->status ?? 'N/A')));
                                
                                $badge = get_status_badge($statusKey);
                            @endphp

                            <span class="whitespace-nowrap px-2.5 py-0.5 rounded-full text-sm font-medium {{ $badge }}">
                                @if($isCheckout)
                                    CHECK OUT
                                @elseif($lease->is_pending_renewal)
                                    PENDING ACTION
                                @else
                                    {{ 
                                        in_array(strtolower($lease->status ?? ''), ['new', 'renew']) 
                                            ? 'CURRENT' 
                                            : strtoupper($lease->status ?? 'N/A') 
                                    }}
                                @endif
                            </span>
                            @if($isCheckout)
                                <div class="mt-2 max-w-[220px] text-xs font-medium leading-relaxed text-black">
                                    {{ $refundLabel }}
                                </div>
                            @endif
                        </td>

                        {{-- Actions (Conditional) --}}
                        @if($showAction)
                            {{-- Action Column --}}
                            @canany(['super-admin', 'leases.upload stamping', 'leases.view agreement', 'leases.cancel lease', 'leases.renew lease', 'leases.check out lease', 'leases.modify lease'])
                            <td class="px-6 py-4" x-data="{ 
                                openUpload: @js($errors->hasAny(['stamping_reference_no', 'stamping_cert']) && old('lease_id') == $lease->id),
                                shake: @js($errors->hasAny(['stamping_reference_no', 'stamping_cert']) && old('lease_id') == $lease->id),
                                errorMessage: '{{ $errors->first('error') }}',
                                activeLease: JSON.parse(sessionStorage.getItem('lastActiveLease') || '{}')
                            }" @click.stop>
                                
                                <div class="flex flex-col gap-3">
                                    
                                    {{-- Stamping Status Badge --}}
                                    @canany(['super-admin', 'leases.upload stamping'])
                                    <div class="min-h-[24px] flex items-center">
                                        @if($lease->stamping_status)
                                            <div class="flex items-center gap-2">
                                                <span class="p-1 bg-emerald-100 text-emerald-600 rounded-full">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path></svg>
                                                </span>
                                                <x-leases.view-stamping-button :lease="$lease" size="sm" />
                                            </div>
                                        @elseif(!in_array(strtolower($lease->status), ['end']))
                                            <span class="text-sm font-semibold text-amber-600 flex items-center gap-1 whitespace-nowrap uppercase">
                                                Pending Stamping
                                            </span>
                                        @else
                                            <span class="text-sm text-gray-400 font-medium uppercase tracking-tighter">
                                                NO STAMPING NEEDED
                                            </span>
                                        @endif
                                    </div>
                                    @endcanany

                                    {{-- Actions Dropdown Menu --}}
                                    <div class="relative" x-data="{ 
                                        openDropdown: false, 
                                        openUpwards: false,
                                        toggleDropdown() {
                                            // If it's about to open, close all other dropdowns first
                                            if (!this.openDropdown) {
                                                window.dispatchEvent(new CustomEvent('close-all-dropdowns'));
                                            }
                                            this.openDropdown = !this.openDropdown;
                                            if (this.openDropdown) {
                                                this.$nextTick(() => {
                                                    const buttonRect = this.$refs.toggleBtn.getBoundingClientRect();
                                                    const estimatedDropdownHeight = 220; 
                                                    const spaceBelow = window.innerHeight - buttonRect.bottom;
                                                    this.openUpwards = spaceBelow < estimatedDropdownHeight;
                                                });
                                            }
                                        }
                                    }" @close-all-dropdowns.window="openDropdown = false">

                                        {{-- Dropdown Toggle Button --}}
                                        <button x-ref="toggleBtn" 
                                                @click="toggleDropdown()" 
                                                type="button"
                                                class="w-full px-3 py-1.5 bg-gray-50 text-gray-700 text-xs font-black rounded-lg border border-gray-200 hover:bg-gray-100 transition-all shadow-sm flex items-center justify-between whitespace-nowrap">
                                            <span>ACTIONS</span>
                                            <svg class="w-4 h-4 transition-transform" :class="openDropdown ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                            </svg>
                                        </button>

                                        {{-- Dropdown Panel --}}
                                        <div x-show="openDropdown" 
                                            @click.away="openDropdown = false"
                                            x-transition:enter="transition ease-out duration-100"
                                            x-transition:enter-start="transform opacity-0 scale-95"
                                            x-transition:enter-end="transform opacity-100 scale-100"
                                            x-transition:leave="transition ease-in duration-75"
                                            x-transition:leave-start="transform opacity-100 scale-100"
                                            x-transition:leave-end="transform opacity-0 scale-95"
                                            :class="openUpwards ? 'bottom-full mb-2' : 'mt-1'"
                                            class="absolute right-0 z-50 bg-white border border-gray-200 rounded-lg shadow-lg py-1 space-y-1 min-w-[160px] whitespace-nowrap"
                                            style="display: none;">

                                            {{-- 1. Upload Stamping --}}
                                            @canany(['super-admin', 'leases.upload stamping'])
                                                @if(!$lease->stamping_status && !in_array(strtolower($lease->status), ['cancelled']))
                                                    <button type="button" 
                                                        @click="openUpload = true; openDropdown = false;"
                                                        class="w-full text-left px-3 py-2 text-sm font-semibold text-indigo-600 hover:bg-indigo-50 transition-colors flex items-center whitespace-nowrap">
                                                        Upload Stamping
                                                    </button>
                                                @endif
                                            @endcanany

                                            {{-- 2. View Agreement --}}
                                            @canany(['super-admin', 'leases.view agreement'])
                                                @if (!empty($lease->document_id))
                                                    <button type="button"
                                                        data-base-content="{{ $lease->documentTemplate?->html_template }}"
                                                        data-title="{{ $lease->documentTemplate?->title }}"
                                                        data-rental-breakdown="{{ !$lease->stamping_status && !$lease->stamping_cert_path ? 'true' : 'false' }}"
                                                        data-rental-basis="{{ json_encode(app(\App\Services\LeaseService::class)->getAgreementRentalBasis($lease)) }}"
                                                        data-replacements="{{ json_encode(app(\App\Services\LeaseService::class)->getAgreementVariables($lease), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) }}"
                                                        @click="viewAgreement($el); openDropdown = false;"
                                                        class="w-full text-left px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors flex items-center">
                                                        View Agreement
                                                    </button>
                                                @endif
                                            @endcanany

                                            {{-- 3. View Refund --}}
                                            @canany(['super-admin', 'leases.view agreement'])
                                                @if(!empty($lease->refund_document_id))
                                                    <button type="button"
                                                        data-template-id="{{ $lease->refund_document_id }}"
                                                        data-lease-id="{{ $lease->id }}"
                                                        data-check-out-date="{{ $lease->checked_out_at?->format('Y-m-d') }}"
                                                        @click="viewRefund($el); openDropdown = false;"
                                                        class="w-full text-left px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors flex items-center">
                                                        View Refund Statement
                                                    </button>
                                                @endif
                                            @endcanany

                                            {{-- 3. Renew Lease --}}
                                            @canany(['super-admin', 'leases.renew lease'])
                                                @if($lease->is_current && !in_array(strtolower($lease->status), ['cancelled', 'check out', 'refunded']))
                                                    <button type="button" 
                                                        @click.stop="window.dispatchEvent(new CustomEvent('open-lease-modal', { detail: { status: 'Renew', leaseId: '{{ $lease->id }}' } })); openDropdown = false;"
                                                        class="w-full text-left px-3 py-2 text-sm font-semibold text-emerald-600 hover:bg-emerald-50 transition-colors flex items-center">
                                                        Renew Lease
                                                    </button>
                                                @endif
                                            @endcanany

                                            {{-- Modify Lease: pops up the shared Modify Lease window (loaded for this lease) --}}
                                            @canany(['super-admin', 'leases.modify lease'])
                                                @if($lease->is_current && strtolower(trim($lease->status ?? '')) !== 'cancelled' && !$lease->isComplete())
                                                    <button type="button"
                                                        @click.stop="$dispatch('open-modify-lease', { leaseId: '{{ $lease->id }}' }); openDropdown = false;"
                                                        class="w-full text-left px-3 py-2 text-sm font-semibold text-indigo-600 hover:bg-indigo-50 transition-colors flex items-center">
                                                        Modify Lease
                                                    </button>
                                                @endif
                                            @endcanany

                                            {{-- 4. Check Out --}}
                                            @canany(['super-admin', 'leases.check out lease'])
                                                @php
                                                    // Get the latest refund status safely
                                                    $latestRefund = $lease->latestRefund;
                                                    
                                                    // Extract string value whether it's an Enum instance, a string, or null
                                                    $rawStatus = $latestRefund?->status;
                                                    if ($rawStatus instanceof \BackedEnum) {
                                                        $rawStatus = $rawStatus->value;
                                                    }
                                                    $refundStatus = strtolower(trim($rawStatus ?? 'none'));
                                                    
                                                    // Ended leases can still complete checkout and refund processing.
                                                    $leaseStatus = strtolower(trim($lease->status ?? ''));
                                                    $isCheckOut = $leaseStatus === 'check out';
                                                    $isPaid = $refundStatus === 'paid';
                                                    
                                                    $canShowCheckout = $leaseStatus !== 'cancelled';
                                                @endphp

                                                {{-- A paid refund is opened with View Refund Statement above. --}}
                                                @if($canShowCheckout && !$isPaid)
                                                    <button type="button" 
                                                        @click.stop="window.dispatchEvent(new CustomEvent('open-lease-modal', { detail: { status: 'Check Out', leaseId: '{{ $lease->id }}' } })); openDropdown = false;"
                                                        class="w-full text-left px-3 py-2 text-sm font-semibold text-amber-600 hover:bg-amber-50 transition-colors flex items-center">
                                                        {{ $latestRefund ? 'Continue Refund' : 'Check Out Lease' }}
                                                    </button>
                                                @endif

                                                @if($lease->canUndoCheckout())
                                                    <button type="button"
                                                        @click.stop="$dispatch('open-undo-checkout', { actionUrl: '{{ route('admin.leases.undo-checkout', $lease->id) }}' }); openDropdown = false;"
                                                        class="w-full text-left px-3 py-2 text-sm font-semibold text-indigo-600 hover:bg-indigo-50 transition-colors flex items-center">
                                                        Undo Check Out
                                                    </button>
                                                @endif
                                            @endcanany
                                            
                                            {{-- 5. Cancel Lease --}}
                                            @canany(['super-admin', 'leases.cancel lease'])
                                                @if($lease->canBeCancelled())
                                                    <button type="button"
                                                        @click="
                                                            openDropdown = false;
                                                            $dispatch('open-lease-confirm-modal', { actionUrl: '{{ route('admin.leases.cancel', $lease->id) }}' })
                                                        "
                                                        class="w-full text-left px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 transition-colors flex items-center">
                                                        Cancel Lease
                                                    </button>
                                                @endif
                                            @endcanany

                                        </div>
                                    </div>

                                    {{-- The Stamping Modal component --}}
                                    @canany(['super-admin', 'leases.upload stamping'])
                                        <div x-show="openUpload" style="display: none;">
                                            <x-modals.lease-stamping-modal :lease="$lease" />
                                        </div>
                                    @endcanany

                                </div>
                            </td>
                            @endcanany
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="text-center py-12 bg-white">
            <h3 class="text-lg font-medium text-slate-900">No leases found</h3>
        </div>
    @endif
    @if($showAction)
        @canany(['super-admin', 'leases.upload stamping'])
            <x-leases.stamping-preview-modal />
        @endcanany
        @canany(['super-admin', 'leases.cancel lease'])
            <x-leases.cancel-lease-modal />
        @endcanany
        @canany(['super-admin', 'leases.check out lease'])
            <x-leases.undo-checkout-modal />
        @endcanany
        @canany(['super-admin', 'leases.modify lease'])
            <x-modals.lease-charges-modal />
        @endcanany
    @endif
</div>
