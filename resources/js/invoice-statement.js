import { documentHtml, printDocument } from './editor/document-layout.js';
import { statementRows } from './statement-rows.js';
import { fillTemplateImages, replaceTemplateVariables } from './template-variable-replacement.js';

const FILTERS = ['from', 'to', 'place', 'payer'];
const noFilters = () => ({ from: '', to: '', place: '', payer: '' });
const LOAD_ERROR = 'Unable to load statement. Please try again.';

/** The chosen template with the statement's own details and lines in place. */
export function filledStatement({ html, variables, items }) {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    fillTemplateImages(parsed, variables);
    // Fill the details before the lines, so text inside a line is never read as a detail.
    parsed.documentElement.innerHTML = replaceTemplateVariables(parsed.documentElement.innerHTML, variables);
    const body = parsed.querySelector('tbody[id^="dynamic-statement-tbody"]');
    if (body) body.innerHTML = statementRows(items);
    return parsed.documentElement.innerHTML;
}

/**
 * The statement window and its print window. The first opening asks for the usual period and,
 * when there is a place filter, for the places; every later request sends the chosen filters.
 */
export function invoiceStatement(endpoint, documentEndpoint, hasPlaces = false) {
    let request = null;
    let opener = null;
    let filled = '';

    return {
        statementLoading: false, loaded: false, error: '', html: '', lastUrl: endpoint,
        places: [], filters: noFilters(), applied: '',
        // What the two dropdowns show; the shared dropdown keeps its choice in an array.
        chosen: { place: [], payer: [] },
        print: { loading: false, template: '', chosen: [], templates: [], paper: '', error: '' },

        openStatement() {
            opener = document.activeElement;
            this.reset();
            this.load(this.firstUrl());
        },

        closeStatement() {
            this.reset();
            opener?.focus();
            opener = null;
        },

        reset() {
            request?.abort();
            request = null;
            Object.assign(this, { statementLoading: false, loaded: false, error: '', html: '', lastUrl: endpoint, filters: noFilters(), chosen: { place: [], payer: [] } });
            this.applied = this.key();
        },

        firstUrl: () => endpoint + (hasPlaces ? '?statement_places=1' : ''),

        key() {
            return JSON.stringify(FILTERS.map(name => this.filters[name] || ''));
        },

        query() {
            return new URLSearchParams(FILTERS.map(name => [`statement_${name}`, this.filters[name] || '']));
        },

        /** Runs whenever a filter changes; nothing happens when it already shows that choice. */
        applyFilters() {
            if (!this.loaded || this.key() === this.applied) return;
            this.applied = this.key();
            return this.load(`${endpoint}?${this.query()}`);
        },

        clearFilters() {
            return this.load(this.firstUrl());
        },

        async load(url) {
            if (this.statementLoading && this.lastUrl === url) return;
            request?.abort();
            const current = request = new AbortController();
            this.lastUrl = url;
            this.statementLoading = true;
            this.error = '';
            try {
                const data = await this.fetchJson(url, current.signal);
                if (typeof data.html !== 'string') throw new Error(LOAD_ERROR);
                if (request !== current) return;
                this.html = data.html;
                if (data.places) this.places = data.places;
                if (url === this.firstUrl()) {
                    this.filters = { ...noFilters(), from: data.from, to: data.to };
                    this.chosen = { place: [], payer: [] };
                }
                this.applied = this.key();
                this.loaded = true;
            } catch (error) {
                if (request === current && error.name !== 'AbortError') this.error = error.message || LOAD_ERROR;
            } finally {
                if (request === current) this.statementLoading = false;
            }
        },

        async fetchJson(url, signal) {
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin', signal,
            });
            const data = await response.json().catch(() => ({}));
            if (response.ok) return data;
            const known = Object.values(data.errors || {}).flat().join(' ') || (response.status < 500 && data.message);
            throw new Error(known || LOAD_ERROR);
        },

        /** Page links inside the results stay in the window. */
        navigate(event) {
            const link = event.target.closest('[data-statement-pagination] a');
            if (!link) return;
            event.preventDefault();
            const url = new URL(link.href);
            const base = new URL(endpoint, window.location.origin);
            if (url.origin === base.origin && url.pathname === base.pathname) return this.load(url.href);
        },

        get canPrint() {
            return this.loaded && !this.statementLoading && !this.error && (!hasPlaces || !!this.filters.place);
        },

        openPrint() {
            if (!this.canPrint) return;
            this.print = { loading: false, template: '', chosen: [], templates: [], paper: '', error: '' };
            this.$dispatch('open-modal', 'invoice-statement-print');
            return this.loadDocument();
        },

        closePrint() {
            this.$dispatch('close-modal', 'invoice-statement-print');
            // The statement window is still open behind it, so the page must stay still.
            this.$nextTick(() => document.body.classList.add('overflow-y-hidden'));
        },

        chooseTemplate(id) {
            if (id && id !== this.print.template) return this.loadDocument(id);
        },

        async loadDocument(template = '') {
            this.print.loading = true;
            this.print.error = '';
            try {
                const query = this.query();
                if (template) query.set('template', template);
                const data = await this.fetchJson(`${documentEndpoint}?${query}`);
                filled = filledStatement(data);
                Object.assign(this.print, { templates: data.templates, template: data.template, chosen: [data.template], paper: documentHtml(filled, { paged: true }) });
            } catch (error) {
                this.print.error = error.message || LOAD_ERROR;
            } finally {
                this.print.loading = false;
            }
        },

        printStatement() {
            if (this.print.paper) printDocument(filled, 'Statement of Account');
        },
    };
}
