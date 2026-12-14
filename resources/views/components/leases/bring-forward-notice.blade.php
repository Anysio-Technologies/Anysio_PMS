{{--
    Renew window box "Previous Deposits & Charges".
    Shows the selected lease's charges in force and the deposits of its whole renewal chain.
    Data: window.leasePreviewData[leaseId].bring_forward (LeaseService::renewalBringForward).
    Fill it with: window.dispatchEvent(new CustomEvent('lease-bring-forward', { detail: { leaseId } }))
    The page shows or hides the box by its id (bring_forward_notice).
--}}
<div id="bring_forward_notice"
     {{ $attributes->merge(['class' => 'hidden col-span-3 p-4 bg-blue-50 border border-blue-200 rounded-lg']) }}
     x-data="{
        loaded: false,
        charges: [],
        deposits: [],
        depositTotalCents: 0,
        load(leaseId) {
            const data = window.leasePreviewData?.[String(leaseId || '')]?.bring_forward || null;
            this.loaded = !!data;
            this.charges = data?.charges || [];
            this.deposits = data?.deposits || [];
            this.depositTotalCents = Number(data?.deposit_total_cents || 0);
        },
        money(cents) {
            return 'RM ' + (Number(cents || 0) / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        frequency(charge) {
            if (charge.charge_type === 'refundable') return 'deposit';
            if (charge.charge_type === 'one_time') return 'one time';
            return charge.frequency || 'recurring';
        }
     }"
     @lease-bring-forward.window="load($event.detail?.leaseId)">
    <p class="text-sm font-semibold text-blue-900">Previous Deposits &amp; Charges</p>

    <template x-if="!loaded">
        <p class="mt-1 text-sm text-gray-500 italic">Select an existing lease to see its charges.</p>
    </template>

    <template x-if="loaded">
        <div class="mt-2 grid grid-cols-1 gap-4 text-sm md:grid-cols-2">
            <div>
                <p class="font-semibold text-blue-900">Current lease charges</p>
                <ul class="mt-1 space-y-1 text-gray-700">
                    <template x-for="(charge, index) in charges" :key="'charge-' + index">
                        <li class="flex justify-between gap-3">
                            <span>
                                <span x-text="charge.name"></span>
                                <span class="text-xs text-gray-500" x-text="'(' + frequency(charge) + ')'"></span>
                            </span>
                            <span class="font-semibold text-gray-900" x-text="money(charge.amount_cents)"></span>
                        </li>
                    </template>
                    <li x-show="charges.length === 0" class="text-gray-500 italic">No charges on this lease.</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-blue-900">Deposits brought forward</p>
                <ul class="mt-1 space-y-1 text-gray-700">
                    <template x-for="(deposit, index) in deposits" :key="'deposit-' + index">
                        <li class="flex justify-between gap-3">
                            <span>
                                <span x-text="deposit.name"></span>
                                <span class="text-xs text-gray-500" x-show="deposit.term_start" x-text="'(term from ' + deposit.term_start + ')'"></span>
                            </span>
                            <span class="font-semibold text-gray-900" x-text="money(deposit.amount_cents)"></span>
                        </li>
                    </template>
                    <li x-show="deposits.length === 0" class="text-gray-500 italic">No deposits on this lease.</li>
                </ul>
                <p class="mt-2 flex justify-between gap-3 border-t border-blue-200 pt-2">
                    <span class="font-semibold text-blue-900">Total deposits</span>
                    <span class="font-bold text-gray-900" x-text="money(depositTotalCents)"></span>
                </p>
            </div>
        </div>
    </template>

    <p class="mt-2 text-xs italic text-blue-600">Deposits are brought forward to the new term. You do not need to add them again.</p>
</div>
