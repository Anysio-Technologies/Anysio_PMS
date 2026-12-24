const SAVE_ERROR = 'Unable to change the format. Please try again.';

/** The format picker of the document preview: choosing previews a template, SAVE FORMAT keeps it on the invoice. */
export function invoiceFormat() {
    return {
        document: '',
        title: '',
        url: '',
        formats: [],
        chosen: [],
        saved: '',
        selected: '',
        saving: false,
        message: '',

        get changed() {
            return !!this.selected && this.selected !== this.saved;
        },

        /** Another document is opening. The picker stays while the same invoice reloads in another format. */
        opening(url = '') {
            if (url && url === this.document) return;
            Object.assign(this, { document: '', title: '', url: '', formats: [], chosen: [], saved: '', selected: '', saving: false, message: '' });
        },

        loaded({ url, title, format }) {
            if (!format) return this.opening();
            Object.assign(this, {
                document: url, title, url: format.url, formats: format.options,
                saved: format.saved, selected: format.selected, chosen: [format.selected],
            });
        },

        choose(id) {
            if (!id || id === this.selected || this.saving) return;
            this.selected = id;
            this.message = '';
            return window.openLeaseInvoiceDocument(this.document, this.title, id);
        },

        async save() {
            if (!this.changed || this.saving) return;
            const { document: opened, selected } = this;
            this.saving = true;
            try {
                const response = await fetch(this.url, {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': window.document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify({ format: selected }),
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error((response.status < 500 && data.message) || SAVE_ERROR);
                if (this.document !== opened) return;
                this.saved = selected;
                this.message = data.message;
            } catch (error) {
                window.showErrorModal(error instanceof TypeError ? SAVE_ERROR : error.message, 'Format not changed');
            } finally {
                if (this.document === opened) this.saving = false;
            }
        },
    };
}
