/**
 * Tenant "Upload Payment Proof" window on My Invoices: one receipt file (photo or PDF), nothing to type.
 * Photos over the limit are made smaller by the shared photo-upload handler (photo-upload-inputs.js) before `changed` runs.
 */
const MAX_BYTES = 5 * 1024 * 1024;
const TYPES = ['image/jpeg', 'image/png', 'application/pdf'];

export function tenantProofUpload() {
    return {
        open: false, action: '', invoiceNo: '', balance: '', file: null, error: '', dragging: false,

        /** The file input sits inside the form component's own Alpine scope, so it is found by id, not $refs. */
        input() { return document.getElementById('proof-upload-file'); },
        show(detail) {
            this.action = detail.action; this.invoiceNo = detail.invoiceNo; this.balance = detail.balance;
            this.error = ''; this.clear(); this.open = true;
        },
        clear() { this.input().value = ''; this.file = null; },
        pick(camera) {
            const input = this.input();
            if (camera) { input.setAttribute('capture', 'environment'); input.accept = 'image/*'; }
            else { input.removeAttribute('capture'); input.accept = '.jpg,.jpeg,.png,.pdf'; }
            input.click();
        },
        drop(event) {
            this.dragging = false;
            const file = event.dataTransfer?.files?.[0];
            if (!file) return;
            const transfer = new DataTransfer();
            transfer.items.add(file);
            const input = this.input();
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },
        changed() {
            const file = this.input().files[0];
            this.error = ''; this.file = null;
            if (!file) return;
            if (!TYPES.includes(file.type)) { this.clear(); this.error = 'The receipt must be a JPG, PNG or PDF file.'; return; }
            if (file.size > MAX_BYTES) { this.clear(); this.error = 'The receipt must be 5 MB or less.'; return; }
            const kb = file.size / 1024;
            this.file = { name: file.name, size: kb >= 1024 ? (kb / 1024).toFixed(1) + ' MB' : Math.max(1, Math.round(kb)) + ' KB' };
        },
        /** Runs before the form's own submit handler: no file, no submit (and no loading spinner). */
        check(event) {
            if (this.input().files.length) return;
            event.preventDefault(); event.stopImmediatePropagation();
            this.error = 'Choose a photo or PDF of your receipt.';
        },
    };
}
