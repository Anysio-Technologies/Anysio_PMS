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

        amountDiffers() {
            const fill = this.receipt.fill;
            const balance = parseFloat(String(this.paymentData?.totalAmount || 0).replace(/,/g, ''));
            return fill.amount != null && Math.abs(parseFloat(fill.amount) - balance) > 0.001;
        },

        useReceiptAmount() {
            const input = this.$root.closest('form').querySelector('input[name=amount_paid]');
            if (input && this.receipt.fill.amount != null) input.value = this.receipt.fill.amount;
        },
    };
}
