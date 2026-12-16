/**
 * Smart Scan in the Record Payment window: reads the tenant's payment proof (once; the server keeps the result),
 * fills the payment fields and lists what was checked against the invoice. Lives inside the payment modal, so
 * `method`, `form`, `paymentData`, `useWallet` and `updatePenalty` are the modal's own.
 */
export function smartReceipt() {
    return {
        receipt: { state: 'none', checks: [], printed: {}, fill: {}, message: '' },

        init() {
            this.$watch('paymentData', () => this.readReceipt());
            this.readReceipt();
        },

        async readReceipt() {
            const proof = this.paymentData?.receiptProof;
            if (!proof?.read_url) { this.receipt = { state: 'none', checks: [], printed: {}, fill: {}, message: '' }; return; }
            this.receipt = { state: 'reading', checks: [], printed: {}, fill: {}, message: '', proof };
            try {
                const token = document.querySelector('meta[name=csrf-token]')?.content || '';
                const response = await fetch(proof.read_url, { method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await response.json().catch(() => ({}));
                if (this.paymentData?.receiptProof !== proof) return;
                if (!response.ok) { this.receipt = { ...this.receipt, state: 'error', message: data.message || 'This receipt could not be read. Type the details from it.' }; return; }
                if (data.locked) { this.receipt = { ...this.receipt, state: 'locked' }; return; }
                this.receipt = { ...this.receipt, state: 'read', checks: data.checks || [], printed: data.printed || {}, fill: data.fill || {} };
                this.fillFromReceipt();
            } catch (error) {
                this.receipt = { ...this.receipt, state: 'error', message: 'This receipt could not be read. Type the details from it.' };
            }
        },

        /** Date, method and reference are filled; the amount only when it equals the balance (see useReceiptAmount). */
        fillFromReceipt() {
            const fill = this.receipt.fill;
            if (this.useWallet) return;
            if (fill.date && fill.date <= new Date().toISOString().slice(0, 10)) {
                this.form.payment_date = fill.date;
                this.updatePenalty?.();
            }
            if (fill.method) this.method = fill.method;
            this.$nextTick(() => {
                const input = this.visibleReference();
                if (input && fill.reference) input.value = fill.reference;
            });
        },

        visibleReference() {
            return [...this.$root.closest('form').querySelectorAll('input[name=transaction_ref]:not([type=hidden])')].find(input => !input.disabled);
        },

        /**
         * The checks to list. The server compares the receipt with the invoice balance; the window also collects a late
         * penalty and a processing fee, which follow the payment date and method, so the amount is compared here again.
         */
        get shownChecks() {
            return (this.receipt.checks || []).map(check => check.kind === 'amount' ? (this.amountCheck() || check) : check);
        },

        balance() {
            return parseFloat(String(this.paymentData?.totalAmount || 0).replace(/,/g, '')) || 0;
        },

        /** Late penalty and processing fee the window adds to the balance now, as [name, amount]. */
        extraCharges() {
            if (this.useWallet || !this.payFull) return [];
            return [['late penalty', parseFloat(this.penaltyDetails?.amount) || 0], ['processing fee', parseFloat(this.processingFeeDetails?.amount) || 0]]
                .filter(([, amount]) => amount > 0);
        },

        /** Null when nothing is added to the balance: the server's check already says it. */
        amountCheck() {
            const paid = parseFloat(this.receipt.fill?.amount);
            const extras = this.extraCharges();
            if (!Number.isFinite(paid) || !extras.length) return null;
            const money = value => 'RM' + Number(value).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const same = (a, b) => Math.abs(a - b) < 0.005;
            const balance = this.balance();
            const due = balance + extras.reduce((sum, [, amount]) => sum + amount, 0);
            const charges = extras.map(([name, amount]) => `the ${name} ${money(amount)}`).join(' and ');
            if (same(paid, due)) return { kind: 'amount', ok: true, text: `Amount ${money(paid)} matches the invoice balance ${money(balance)} plus ${charges}.` };
            if (same(paid, balance)) return { kind: 'amount', ok: false, text: `The receipt shows ${money(paid)}: the invoice balance, without ${charges}.` };
            return { kind: 'amount', ok: false, text: `The receipt shows ${money(paid)}, but the amount to collect is ${money(due)}: the invoice balance ${money(balance)} plus ${charges}.` };
        },

        amountDiffers() {
            const fill = this.receipt.fill;
            const due = this.balance() + this.extraCharges().reduce((sum, [, amount]) => sum + amount, 0);
            return fill.amount != null && Math.abs(parseFloat(fill.amount) - due) > 0.001;
        },

        useReceiptAmount() {
            const input = this.$root.closest('form').querySelector('input[name=amount_paid]');
            if (input && this.receipt.fill.amount != null) input.value = this.receipt.fill.amount;
        },
    };
}
