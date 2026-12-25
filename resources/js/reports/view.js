import { chartPictures } from './charts.js';
import { filledReport } from './document.js';
import { requestJson } from './request.js';

const PRINT_CHART = { width: 420, height: 250 };
let printSequence = 0;

/** What a result looks like before the first answer arrives. */
export const emptyResult = () => ({ columns: [], rows: [], charts: [], count: 0, count_label: '', page: 1, pages: 1, sort: null, hidden_columns: 0, stamp: 0 });

let received = 0;
/** An answer from the server with its own stamp. Rows are keyed by it: Alpine does not refresh a badge's colour when it reuses a row. */
export const stamped = data => ({ ...data, stamp: ++received });

/** One saved report. The date, the order and the page change what is shown; nothing here is saved. */
export function reportView({ dataUrl, documentUrl, date, title, hasCharts }) {
    let request = null;

    return {
        result: emptyResult(), loading: true, error: '',
        // null = the date saved in the report; '' = all dates.
        period: date?.period ?? '', from: date?.from ?? '', to: date?.to ?? '', dateChanged: false, chosenSort: null,

        init() {
            // The dates of "between two dates" load as soon as one of them is picked.
            ['from', 'to'].forEach(name => this.$watch(name, () => { if (this.period === 'between') { this.dateChanged = true; this.load(); } }));
            this.load();
        },

        choosePeriod(value) {
            if (value === this.period) return;
            this.period = value;
            this.dateChanged = true;
            if (value === 'between' && !this.from && !this.to) return;
            this.load();
        },

        sortBy(code) {
            const now = this.result.sort;
            this.chosenSort = { field: code, dir: now?.field === code && now.dir === 'asc' ? 'desc' : 'asc' };
            this.load({ charts: false });
        },

        goTo(page) {
            if (page >= 1 && page <= this.result.pages) this.load({ page, charts: false });
        },

        query() {
            return {
                ...(this.dateChanged ? { period: this.period, from: this.period === 'between' ? this.from : '', to: this.period === 'between' ? this.to : '' } : {}),
                ...(this.chosenSort ? { sort: this.chosenSort.field, dir: this.chosenSort.dir } : {}),
            };
        },

        async load({ page = 1, charts = true } = {}) {
            request?.abort();
            const current = request = new AbortController();
            // Charts still on their way must come with the next answer.
            const withCharts = charts || !this.chartsReady;
            if (withCharts) this.chartsReady = false;
            this.loading = true;
            this.error = '';
            try {
                const data = await requestJson(`${dataUrl}?${new URLSearchParams({ ...this.query(), page, charts: withCharts ? 1 : 0 })}`, { signal: current.signal });
                if (request !== current) return;
                this.result = stamped({ ...data, charts: data.charts ?? this.result.charts });
                this.chartsReady = true;
            } catch (error) {
                if (request === current && error.name !== 'AbortError') this.error = error.message;
            } finally {
                if (request === current) this.loading = false;
            }
        },
        chartsReady: false,

        /** The report in the same preview window as invoices, filled in with a template (the first one when none is chosen). */
        async openPrint(template = '', charts = hasCharts) {
            const requestId = `report-document-${++printSequence}`;
            const send = (name, detail) => window.dispatchEvent(new CustomEvent(name, { detail: { requestId, ...detail } }));
            send('open-lease-preview-loading', { title });
            try {
                const data = await requestJson(`${documentUrl}?${new URLSearchParams({ ...this.query(), charts: charts ? 1 : 0, ...(template ? { template } : {}) })}`);
                const pictures = await chartPictures(data.result.charts, PRINT_CHART.width, PRINT_CHART.height);
                if (requestId !== `report-document-${printSequence}`) return;
                send('statement-templates-loaded', { templates: data.templates, current: data.template, choose: id => this.openPrint(id, charts) });
                if (hasCharts) send('report-charts-loaded', { charts, change: value => this.openPrint(data.template, value) });
                send('open-lease-preview', { title, content: filledReport(data, pictures), wide: data.landscape });
            } catch (error) {
                send('lease-preview-error', { message: error.message });
            }
        },
    };
}

/** "Include charts" in the document preview. Shows only for a report that has charts. */
export function reportPrintOptions() {
    return {
        requestId: null, shown: false, charts: true, change: null,

        opening(requestId = null) {
            this.requestId = requestId;
            if (!String(requestId ?? '').startsWith('report-document-')) this.shown = false;
        },

        loaded({ requestId, charts, change }) {
            if (requestId === this.requestId) Object.assign(this, { shown: true, charts, change });
        },
    };
}
