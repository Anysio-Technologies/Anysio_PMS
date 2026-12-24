@props(['maintenance', 'chargeAgain' => false])
{{-- Also used to invoice a completed job later: no invoice yet (Create Invoice) or its invoice was voided (Charge Again). No evidence step. --}}
@php
    $modal = $chargeAgain ? 'recharge-maintenance' : 'complete-maintenance';
    $chargeTitle = $maintenance->chargeActionLabel();
@endphp
<x-modal :name="$modal" :centered="true" :overflow-visible="true" :shake-on-backdrop="true">
    <x-form.form :data-maintenance-form="$chargeAgain ? 'recharge' : 'complete'" data-reload="true" :async="true" method="POST"
        :action="route($chargeAgain ? 'admin.maintenance.work-orders.charge-again' : 'admin.maintenance.work-orders.complete', $maintenance)" class="space-y-4 p-6">
        <input type="hidden" name="version" value="{{ $maintenance->version }}">
        <div class="flex items-center justify-between gap-4">
            <h2 class="text-xl font-semibold">{{ $chargeAgain ? $chargeTitle : 'Confirm completion' }}</h2>
            <button type="button" aria-label="{{ $chargeAgain ? 'Close '.$chargeTitle : 'Close Confirm Completion' }}" :disabled="loading"
                x-on:click="$dispatch('close-modal', @js($modal))" class="rounded-md p-1 text-gray-400 hover:text-gray-600 disabled:opacity-50">
                <svg class="h-6 w-6" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>
        @if($chargeAgain)
            @if($maintenance->invoice)
                <p class="text-sm text-gray-600">Invoice {{ $maintenance->invoice->invoice_no }} was voided. Choose who pays and the amount again to create a new invoice. The voided invoice stays in the history, and any money paid on it is in the payer's wallet, so tick Apply Wallet when you record the payment.</p>
            @else
                <p class="text-sm text-gray-600">This job has no invoice yet. Choose who pays and the amount to create an invoice for this job only. To bill several jobs of the same tenant or owner on one invoice, tick them on the Maintenance list and click Create Invoice instead.</p>
            @endif
        @else
            <p class="text-sm text-gray-600">Evidence is optional, then choose who pays for this job and how much. @if($maintenance->ticket_id)Saved completion evidence will be visible to the tenant in the original conversation.@else Evidence is saved with this maintenance record.@endif Completion cannot be reopened or edited.</p>
            <x-maintenance.files />
        @endif
        @php
            $payers = $maintenance->payerOptions();
            $charge = isset($payers['tenant']) || isset($payers['owner']) ? app(\App\Services\MaintenanceService::class)->chargeOptions($maintenance) : null;
            $asksAmount = $charge && $maintenance->source_type !== 'refund';
            // Charge Again starts from the voided charge, so only the mistake needs changing.
            $leaseIds = array_column($charge['leases'] ?? [], 'value');
            $startPayer = count($payers) === 1 ? [array_key_first($payers)] : ($chargeAgain && isset($payers[$maintenance->paid_by]) ? [$maintenance->paid_by] : []);
            $startLease = $charge && count($leaseIds) === 1 ? [$leaseIds[0]] : ($chargeAgain && in_array($maintenance->charged_lease_id, $leaseIds, true) ? [$maintenance->charged_lease_id] : []);
            if ($charge && $chargeAgain && (int) $maintenance->charge_cents > 0) $charge['amount'] = number_format($maintenance->charge_cents / 100, 2, '.', '');
        @endphp
        <div class="space-y-4" x-data="{ paidBy: @js($startPayer), chargedLease: @js($startLease), checkedOut: @js($charge['checked_out'] ?? []) }">
            <div>
                <x-form.input-label for="maintenance-paid-by" value="Who Pays" :required="true" />
                @if(count($payers) === 1)
                    <input type="hidden" name="paid_by" value="{{ array_key_first($payers) }}">
                    <x-form.text-input id="maintenance-paid-by" :value="reset($payers)" readonly class="bg-gray-50 text-gray-600" />
                    <p class="mt-1 text-xs text-gray-500">{{ $maintenance->isOutsider() ? 'An outsider job is paid by the outsider.' : 'This job came from a checkout deduction, so the tenant pays. It was already deducted from the deposit.' }}</p>
                @else
                    <x-form.input-select id="maintenance-paid-by" name="paid_by" :options="$payers" x-model="paidBy" disabled-when="loading" placeholder="Select who pays" required />
                @endif
            </div>
            @if($asksAmount)
                @php
                    $hasLeases = !empty($charge['leases']);
                    // Payers that are invoiced: the tenant (when a lease ran that day) and the place's owner.
                    $invoicedPayers = array_keys(array_filter(['tenant' => $hasLeases && isset($payers['tenant']), 'owner' => isset($payers['owner'])]));
                @endphp
                @if(isset($payers['tenant']))
                <div x-show="paidBy[0] === 'tenant'" x-cloak class="space-y-4">
                    @if(!$hasLeases)
                        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">No lease was running on this place on {{ $charge['reported_on'] }}, the day this job was reported. Choose Owner instead.</p>
                    @elseif(count($charge['leases']) === 1)
                        <div>
                            <x-form.input-label for="maintenance-charged-lease" value="Tenant's Lease" />
                            <input type="hidden" name="charged_lease_id" value="{{ $charge['leases'][0]['value'] }}" x-bind:disabled="paidBy[0] !== 'tenant'">
                            <x-form.text-input id="maintenance-charged-lease" :value="$charge['leases'][0]['label']" readonly class="bg-gray-50 text-gray-600" />
                        </div>
                    @else
                        <div>
                            <x-form.input-label for="maintenance-charged-lease" value="Tenant's Lease" :required="true" />
                            <x-form.input-select id="maintenance-charged-lease" name="charged_lease_id" :options="$charge['leases']" x-model="chargedLease" disabled-when="loading" placeholder="Select the lease that pays" />
                            <p class="mt-1 text-xs text-gray-500">More than one lease was running here on {{ $charge['reported_on'] }}. Choose who pays.</p>
                        </div>
                    @endif
                </div>
                @endif
                @if(isset($payers['owner']))
                <div x-show="paidBy[0] === 'owner'" x-cloak>
                    @if($charge['owner']['error'])
                        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">{{ $charge['owner']['error'] }}</p>
                    @else
                        <x-form.input-label for="maintenance-charged-owner" value="Owner" />
                        <x-form.text-input id="maintenance-charged-owner" :value="$charge['owner']['name']" readonly class="bg-gray-50 text-gray-600" />
                    @endif
                </div>
                @endif
                <div x-show="@js($invoicedPayers).includes(paidBy[0])" x-cloak>
                    <x-form.input-label for="maintenance-charge-amount" value="Charge Amount (RM)" :required="true" />
                    <x-form.text-input id="maintenance-charge-amount" name="charge_amount" type="text" inputmode="decimal" pattern="\d{1,8}(\.\d{1,2})?"
                        :value="$charge['can_invoice'] || !$chargeAgain ? $charge['amount'] : '0'" required placeholder="0.00" title="Enter an amount like 25 or 25.50" x-bind:disabled="loading || !{{ Js::from($invoicedPayers) }}.includes(paidBy[0])" />
                    <p class="mt-1 text-xs text-gray-500">
                        @if(!$chargeAgain)
                            Starts at the job's cost (price × quantity). Change it if needed, or enter 0 to not charge.
                            No invoice is created yet. To bill it, tick it with other jobs for the same
                            <span x-show="paidBy[0] !== 'owner'">tenant</span><span x-show="paidBy[0] === 'owner'">owner</span>
                            on the Maintenance list and click Create Invoice, so they share one invoice.
                        @elseif($charge['can_invoice'])
                            {{ $chargeAgain && (int) $maintenance->charge_cents > 0 ? 'Starts at the earlier charge.' : "Starts at the job's cost (price × quantity)." }} Change it if needed, or enter 0 to not charge.
                            <span x-show="paidBy[0] === 'tenant'">A tenant invoice is created on the lease. Record the payment or void it here or on the lease page. If it is still unpaid at checkout, it is taken from the deposit.</span>
                            <span x-show="paidBy[0] === 'owner'">An owner invoice is created for this place. Record the payment or void it here or on the owner's page. The owner's wallet pays it if auto-pay is on.</span>
                        @else
                            You can't create invoices, so enter 0 or ask a manager to do this.
                        @endif
                    </p>
                    <p x-show="paidBy[0] === 'tenant' && checkedOut.includes(chargedLease[0])" x-cloak class="mt-2 rounded-md bg-amber-50 p-2 text-xs text-amber-800">This tenant has already checked out, so the deposit can't be used. The invoice must be paid directly.</p>
                </div>
            @endif
        </div>
        @if($chargeAgain)
            <x-maintenance.invoice-remarks />
        @endif
        <p data-maintenance-error role="alert" class="whitespace-pre-line text-red-700"></p>
        <div class="flex justify-end gap-2">
            <x-form.secondary-button type="button" ::disabled="loading" x-on:click="$dispatch('close-modal', {{ Js::from($modal) }})">Cancel</x-form.secondary-button>
            <x-form.primary-button loading="loading">{{ $chargeAgain ? 'Create invoice' : 'Confirm completed' }}</x-form.primary-button>
        </div>
    </x-form.form>
</x-modal>
