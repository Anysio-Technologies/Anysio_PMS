{{-- Smart Scan in Record Payment: what the tenant's payment proof says, checked against the invoice. --}}
<div x-data="smartReceipt" x-show="receipt.state !== 'none'" x-cloak class="space-y-2 rounded-xl border p-3 text-sm"
    :class="receipt.state === 'locked' ? 'border-gray-200 bg-gray-50' : 'border-indigo-200 bg-indigo-50/60'">
    <div class="flex flex-wrap items-center gap-2">
        <span class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-white px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-indigo-700">
            <svg aria-hidden="true" class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l1.8 5.6L19.5 9l-5.7 1.6L12 16l-1.8-5.4L4.5 9l5.7-1.4z" /></svg>
            Smart Scan
        </span>
        <span class="font-semibold text-slate-800" x-show="receipt.state === 'reading'">Reading the tenant's payment proof…</span>
        <span class="font-semibold text-slate-800" x-show="receipt.state === 'read'">Read from the payment proof. Check before you confirm.</span>
        <span class="font-semibold text-slate-700" x-show="receipt.state === 'locked'">Fill these details from the tenant's receipt</span>
    </div>
    <p x-show="receipt.state === 'locked'" class="text-xs text-gray-600">Smart Scan is a paid add-on. Ask Anysio to turn it on for your account.</p>
    <p x-show="receipt.state === 'error'" class="text-xs text-amber-800" x-text="receipt.message"></p>
    <ul x-show="receipt.state === 'read'" class="space-y-1">
        <template x-for="check in receipt.checks" :key="check.text">
            <li class="flex gap-2 text-xs" :class="check.ok ? 'text-emerald-800' : 'text-rose-700 font-semibold'">
                <span aria-hidden="true" x-text="check.ok ? '✓' : '!'"></span><span x-text="check.text"></span>
            </li>
        </template>
    </ul>
    <template x-if="receipt.state === 'read' && amountDiffers()">
        <x-form.secondary-button type="button" @click="useReceiptAmount()"><span x-text="'Use RM ' + receipt.fill.amount + ' from the receipt'"></span></x-form.secondary-button>
    </template>
    <p x-show="receipt.state === 'read'" class="text-xs text-slate-500">Payment date, method and reference were filled in from the receipt. Change anything that is wrong.</p>
</div>
