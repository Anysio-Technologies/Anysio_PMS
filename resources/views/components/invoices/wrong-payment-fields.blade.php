{{--
    "Wrong payment received" in every Void Invoice box. Shows only when the invoice has a recorded payment.
    Place it inside the form, then dispatch the given event when the box opens:
    { url: the invoice's recorded-payment address, wrongPayment, receivedAmount } (the last two refill it after an error).
--}}
@props(['event'])
@php $fieldId = 'received-amount-'.$event; @endphp
<div x-data="{
        recorded: 0,
        wrong: false,
        received: '',
        failed: false,
        url: '',
        async check(detail) {
            const url = detail?.url || '';
            Object.assign(this, { url, recorded: 0, wrong: false, received: '', failed: false });
            if (!url) return;
            try {
                const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (!response.ok) throw new Error();
                const result = await response.json();
                // Another invoice was opened while this one was loading.
                if (this.url !== url) return;
                this.recorded = Number(result.recorded_cents) || 0;
                this.wrong = this.recorded > 0 && !!detail.wrongPayment;
                this.received = detail.receivedAmount || '';
            } catch (error) {
                if (this.url === url) this.failed = true;
            }
        },
        get receivedCents() { return Math.round(Number(this.received) * 100); },
        get valid() { return this.received !== '' && this.receivedCents >= 0 && this.receivedCents < this.recorded; },
        rm(cents) { return 'RM ' + (cents / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    }" x-on:{{ $event }}.window="check($event.detail)">
    <p x-show="failed" x-cloak role="alert" class="text-sm text-red-700">The payment on this invoice could not be checked. If the payment was recorded wrongly, close this box and open it again.</p>
    <div x-show="recorded > 0" x-cloak class="space-y-4">
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <x-form.checkbox name="wrong_payment" value="1" x-model="wrong" x-bind:disabled="recorded <= 0"
                x-on:change="if (wrong) $nextTick(() => $refs.received.focus())" />
            <span>Wrong payment received</span>
        </label>
        <div x-show="wrong">
            <x-form.input-label :for="$fieldId" value="Actual Amount Received (RM)" :required="true" class="mb-1" />
            <x-form.text-input :id="$fieldId" x-ref="received" type="number" name="received_amount" x-model="received"
                min="0" step="0.01" inputmode="decimal" placeholder="0.00" x-bind:max="(recorded - 1) / 100" x-bind:required="wrong" x-bind:disabled="!wrong" />
            <p class="mt-1 text-sm text-gray-500">
                Recorded as received: <span class="font-semibold" x-text="rm(recorded)"></span>.
                <span x-show="valid">Of this, only <span class="font-semibold" x-text="rm(receivedCents)"></span> goes to the wallet.</span>
                <span x-show="!valid">Enter less than this, or 0 if nothing was received.</span>
            </p>
        </div>
    </div>
</div>
