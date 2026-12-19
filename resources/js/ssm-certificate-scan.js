/**
 * Profile -> Company Information: reads an SSM certificate and fills the company fields for the user to check.
 * Nothing is saved until the user clicks Save. Photos reach the change handler already made smaller by
 * photo-upload-inputs.js.
 */
export function ssmCertificateScan(url) {
    return {
        scan: { state: 'idle', message: '', confidence: 'high', filled: [] },
        version: 0,

        async read(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            const version = ++this.version;
            this.scan = { state: 'reading', message: '', confidence: 'high', filled: [] };
            const body = new FormData();
            body.append('certificate', file);
            try {
                const token = document.querySelector('meta[name=csrf-token]')?.content || '';
                const response = await fetch(url, { method: 'POST', body, credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await response.json().catch(() => ({}));
                if (version !== this.version) return;
                if (!response.ok) {
                    this.scan = { ...this.scan, state: 'error', message: data.message || 'This certificate could not be read. Type the details from it.' };
                    return;
                }
                this.scan = { state: 'read', message: '', confidence: data.confidence, filled: this.fill(data.fill || {}) };
            } catch (error) {
                if (version === this.version) this.scan = { ...this.scan, state: 'error', message: 'This certificate could not be read. Type the details from it.' };
            } finally {
                if (version === this.version) event.target.value = '';
            }
        },

        /** Puts each value in its field and returns the labels of the fields that changed. */
        fill(values) {
            const form = this.$root.closest('form');
            return Object.entries(values).flatMap(([name, value]) => {
                const input = form.querySelector(`[name="${name}"]`);
                if (!input || input.value === value) return [];
                input.value = value;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                return [form.querySelector(`label[for="${input.id}"]`)?.textContent.trim() || name];
            });
        },
    };
}
