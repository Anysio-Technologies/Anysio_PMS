import { uniqueFileNames } from './document-pdf/file-names.js';

const LIST_ERROR = 'Unable to load the invoices. Please try again.';
const DOWNLOAD_ERROR = 'The download could not be finished. Check your internet connection and try again.';

const loadPdfTools = async () => {
    const [{ createPdfRenderer }, { createZip }] = await Promise.all([import('./document-pdf/renderer.js'), import('./document-pdf/zip.js')]);
    return { createPdfRenderer, createZip };
};

const isoDate = date => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
const thisMonth = () => {
    const today = new Date();
    return { from: isoDate(new Date(today.getFullYear(), today.getMonth(), 1)), to: isoDate(today) };
};
const dayFirst = iso => iso.split('-').reverse().join('-');

function saveFile(blob, name) {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
}

/**
 * Print All Invoices: lists the invoices of a period, lets the user take some out, and downloads the rest
 * as one PDF each in a zip. The browser makes the files, so they look the same as the preview.
 */
export function invoicePrint({ listUrl, documentsUrl, batchSize }, { loadTools = loadPdfTools, save = saveFile } = {}) {
    let request = null;
    let download = null;
    const warnBeforeLeaving = event => event.preventDefault();

    return {
        filters: thisMonth(), applied: '',
        loading: false, loaded: false, error: '',
        invoices: [], removed: [], total: 0, withoutFormat: 0,
        downloading: false, done: 0,

        open() {
            this.filters = thisMonth();
            this.removed = [];
            return this.load();
        },

        close() {
            request?.abort();
            request = null;
            this.stop();
            Object.assign(this, { loading: false, loaded: false, error: '', invoices: [], removed: [], total: 0, withoutFormat: 0, applied: '' });
        },

        /** Runs whenever a date changes; nothing happens when the list already shows those dates. */
        applyFilters() {
            if (this.applied && this.applied !== this.key()) return this.load();
        },

        key() {
            return `${this.filters.from}|${this.filters.to}`;
        },

        async load() {
            request?.abort();
            const current = request = new AbortController();
            this.applied = this.key();
            this.loading = true;
            this.error = '';
            try {
                const query = new URLSearchParams({ print_from: this.filters.from, print_to: this.filters.to });
                const data = await this.send(`${listUrl}?${query}`, { signal: current.signal }, LIST_ERROR);
                if (request !== current) return;
                Object.assign(this, { invoices: data.invoices, total: data.total, withoutFormat: data.without_format, loaded: true });
            } catch (error) {
                if (request === current && error.name !== 'AbortError') Object.assign(this, { error: error.message, invoices: [], total: 0, withoutFormat: 0 });
            } finally {
                if (request === current) this.loading = false;
            }
        },

        async send(url, options, fallback) {
            const response = await fetch(url, {
                credentials: 'same-origin', ...options,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...options.headers },
            }).catch(error => { throw error.name === 'AbortError' ? error : new Error(fallback); });
            const data = await response.json().catch(() => null);
            if (response.ok && data) return data;
            if ([401, 419].includes(response.status)) throw new Error('Your session has ended. Refresh the page and sign in again.');
            throw new Error(Object.values(data?.errors || {}).flat().join(' ') || (response.status < 500 && data?.message) || fallback);
        },

        get chosen() {
            const removed = new Set(this.removed);
            return this.invoices.filter(invoice => !removed.has(invoice.id));
        },

        get removedHere() {
            return this.invoices.length - this.chosen.length;
        },

        remove(id) {
            this.removed.push(id);
        },

        restoreAll() {
            this.removed = [];
        },

        get canDownload() {
            return this.loaded && !this.loading && !this.error && !this.downloading && this.chosen.length > 0;
        },

        get progress() {
            return this.chosen.length ? Math.round(this.done / this.chosen.length * 100) : 0;
        },

        stop() {
            download?.abort();
        },

        async download() {
            if (!this.canDownload) return;
            const current = download = new AbortController();
            const invoices = [...this.chosen];
            const zipName = `Invoices ${dayFirst(this.filters.from)} to ${dayFirst(this.filters.to)}.zip`;
            const failed = [];
            const incomplete = [];
            let renderer = null;
            this.downloading = true;
            this.done = 0;
            window.addEventListener('beforeunload', warnBeforeLeaving);
            try {
                const { createPdfRenderer, createZip } = await loadTools().catch(() => { throw new Error(DOWNLOAD_ERROR); });
                renderer = createPdfRenderer();
                const zip = createZip();
                const nameFor = uniqueFileNames();
                for (let start = 0; start < invoices.length; start += batchSize) {
                    const batch = invoices.slice(start, start + batchSize);
                    const { templates, documents } = await this.documentsFor(batch, current.signal);
                    const byId = new Map(documents.map(entry => [entry.id, entry]));
                    for (const invoice of batch) {
                        current.signal.throwIfAborted();
                        const entry = byId.get(invoice.id);
                        try {
                            if (!entry) throw new Error('Invoice no longer available');
                            const content = window.fillDocumentTemplate('invoice', templates[entry.template], entry.variables, entry.items);
                            const { file, missingPictures } = await renderer.render(content, `Invoice ${invoice.invoice_no}`);
                            zip.add(nameFor(`${invoice.invoice_no} ${invoice.billed_to}`, 'pdf'), file);
                            if (missingPictures) incomplete.push(invoice.invoice_no);
                        } catch (error) {
                            console.error(`Invoice ${invoice.invoice_no}:`, error);
                            failed.push(invoice.invoice_no);
                        }
                        this.done++;
                    }
                }
                current.signal.throwIfAborted();
                if (failed.length < invoices.length) save(zip.finish(), zipName);
                this.report(failed, incomplete, invoices.length);
            } catch (error) {
                if (!current.signal.aborted) window.showErrorModal(error.message || DOWNLOAD_ERROR, 'Invoices not downloaded');
            } finally {
                renderer?.destroy();
                window.removeEventListener('beforeunload', warnBeforeLeaving);
                if (download === current) Object.assign(this, { downloading: false, done: 0 });
            }
        },

        documentsFor(batch, signal) {
            return this.send(documentsUrl, {
                method: 'POST', signal,
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: JSON.stringify({ ids: batch.map(invoice => invoice.id) }),
            }, DOWNLOAD_ERROR);
        },

        /** Never leave the user thinking the zip is complete when it is not. */
        report(failed, incomplete, total) {
            const names = list => list.slice(0, 10).join(', ') + (list.length > 10 ? ` and ${list.length - 10} more` : '');
            const messages = [];
            if (failed.length) messages.push(`${failed.length} of ${total} invoices are not in the zip: ${names(failed)}. Open them one by one to check them, then try again.`);
            if (incomplete.length) messages.push(`A picture is missing on ${incomplete.length} invoice(s): ${names(incomplete)}. Upload the picture again in Templates or your company profile.`);
            if (messages.length) window.showErrorModal(messages.join(' '), failed.length ? 'Some invoices were left out' : 'Some pictures are missing');
        },
    };
}
