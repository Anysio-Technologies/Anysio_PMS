const SAVE_ERROR = 'Unable to change the format. Please try again.';

/** The format picker of the document preview. Choosing a template saves it on the invoice and shows the invoice again. */
export function invoiceFormat() {
    return {
        document: '',
        title: '',
        url: '',
        formats: [],
        chosen: [],
        current: '',
        saving: false,
        saved: false,

        /** Another document is opening. The picker stays while the same invoice reloads in its new format. */
        opening(url = '') {
            if (url && url === this.document) return;
            Object.assign(this, { document: '', title: '', url: '', formats: [], chosen: [], current: '', saving: false, saved: false });
        },

        loaded({ url, title, format }) {
            if (!format) return this.opening();
            Object.assign(this, { document: url, title, url: format.url, formats: format.options, current: format.current, chosen: [format.current] });
        },

        async choose(id) {
            if (!id || id === this.current || this.saving) return;
            const opened = this.document;
            this.saving = true;
            this.saved = false;
            try {
                const response = await fetch(this.url, {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': window.document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify({ format: id }),
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error((response.status < 500 && data.message) || SAVE_ERROR);
                if (this.document !== opened) return;
                this.current = id;
                this.saved = true;
                window.openLeaseInvoiceDocument(this.document, this.title);
            } catch (error) {
                if (this.document === opened) this.chosen = [this.current];
                window.showErrorModal(error instanceof TypeError ? SAVE_ERROR : error.message, 'Format not changed');
            } finally {
                if (this.document === opened) this.saving = false;
            }
        },
    };
}
