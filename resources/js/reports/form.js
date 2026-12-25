import { moveTo, startDrag } from '../drag-order.js';
import { CHART_KINDS } from './chart-options.js';
import { requestJson } from './request.js';
import { emptyResult, stamped } from './view.js';

const PREVIEW_DELAY = 350;
const COUNT = 'count';
const RULES = {
    text: [['has', 'contains'], ['is', 'is exactly']],
    choice: [['is', 'is'], ['not', 'is not']],
    money: [['gt', 'more than'], ['lt', 'less than']],
    number: [['gt', 'more than'], ['lt', 'less than']],
};
export const asOptions = pairs => pairs.map(([value, label]) => ({ value, label }));

const isDate = field => ['date', 'month'].includes(field?.type);

/** What a chart of this topic can be drawn for, split by, and show. */
export const chartChoices = topic => ({
    by: topic.fields.filter(field => field.groups).map(field => [field.code, field.type === 'date' ? `${field.label} (month)` : field.label]),
    split: topic.fields.filter(field => field.groups && !isDate(field) && field.type === 'choice').map(field => [field.code, field.label]),
    show: [...topic.fields.filter(field => field.type === 'money').map(field => [field.code, field.short]), [COUNT, topic.countLabel]],
});

/** The chart with its settings made to fit its kind, so every choice gives something that can be drawn. */
export function fitChart(chart, topic) {
    const needs = CHART_KINDS[chart.kind].needs;
    const { split, show } = chartChoices(topic);
    const fitted = { ...chart, show: chart.show.length ? chart.show.slice() : [show[0][0]] };
    const amounts = show.map(([code]) => code).filter(code => code !== COUNT);
    if (needs === 'two') {
        fitted.show = fitted.show.filter(code => code !== COUNT);
        for (const code of amounts) if (fitted.show.length < 2 && !fitted.show.includes(code)) fitted.show.push(code);
        // Fewer than two amounts in this topic: a plain column chart says the same.
        if (fitted.show.length < 2) return { ...fitted, kind: 'column', show: chart.show.length ? chart.show : [show[0][0]] };
    }
    if (fitted.show.includes(COUNT)) fitted.show = [COUNT];
    if (needs === 'one' || needs === 'two') fitted.split = '';
    if (fitted.split === fitted.by) fitted.split = '';
    if (needs === 'split' && !fitted.split) {
        const usual = ['status', 'type', 'method', 'by'].filter(code => split.some(([known]) => known === code));
        fitted.split = [...usual, ...split.map(([code]) => code)].find(code => code !== fitted.by) || '';
    }
    if (needs === 'one' || fitted.split) fitted.show = fitted.show.slice(0, 1);
    return fitted;
}

/** Create or edit a report. Every choice shows in the preview at once; nothing is saved before Save. */
export function reportForm({ topics, topicCode, report, definition, urls, csrf, account, isNew, maxCharts }) {
    let request = null;
    let timer = null;
    let sequence = 0;
    const id = () => `i${++sequence}`;
    const topicOf = code => topics.find(topic => topic.code === code);
    const startOf = topic => ({ columns: [], date: topic.start.date, filters: [], group: null, totals_only: false, sort: null,
        charts: [fitChart({ title: '', kind: 'column', by: topic.fields.some(field => field.code === 'property') ? 'property' : chartChoices(topic).by[0][0], split: '', show: [] }, topic)] });
    const read = (saved, topic) => ({
        columns: saved.columns.slice(),
        dateField: saved.date?.field ?? topic.start.date?.field ?? '', period: saved.date?.period ?? '', from: saved.date?.from ?? '', to: saved.date?.to ?? '',
        filters: saved.filters.map(filter => ({ ...filter, id: id() })),
        group: saved.group ?? '', totalsOnly: !!saved.totals_only, sort: saved.sort,
        charts: saved.charts.map(chart => ({ ...chart, split: chart.split ?? '', id: id() })),
    });

    return {
        name: report.name, shared: report.shared, topicCode,
        chosen: read(definition ?? startOf(topicOf(topicCode)), topicOf(topicCode)),
        choiceLists: {}, openChart: '', dragging: '', highlight: '',
        result: emptyResult(), loading: false, error: '', summary: '', saving: false, changed: false,

        init() {
            this.loadChoices();
            this.preview();
            this.$watch('chosen', () => { this.changed = true; this.later(); });
            this.$watch('name', () => { this.changed = true; });
            this.$watch('shared', () => { this.changed = true; });
            window.addEventListener('beforeunload', event => { if (this.changed && !this.saving) event.preventDefault(); });
        },

        get topic() { return topicOf(this.topicCode); },
        get topicOptions() { return topics.map(topic => ({ value: topic.code, label: topic.name })); },
        field(code) { return this.topic.fields.find(field => field.code === code); },
        get sections() { return [...new Set(this.topic.fields.map(field => field.section))].map(name => ({ name, fields: this.topic.fields.filter(field => field.section === name) })); },
        get dateFields() { return this.topic.fields.filter(isDate).map(field => ({ value: field.code, label: field.label })); },
        get filterFields() { return this.topic.fields.filter(field => !isDate(field)).map(field => ({ value: field.code, label: field.label })); },
        get groupOptions() { return [{ value: 'none', label: 'No grouping' }, ...this.topic.fields.filter(field => field.groups).map(field => ({ value: field.code, label: field.type === 'date' ? `${field.label} (month)` : field.label }))]; },
        rulesOf(filter) { return asOptions(RULES[this.field(filter.field).type]); },
        valuesOf(filter) { return (this.choiceLists[filter.field] || []).map(value => ({ value, label: value })); },

        /** Other data has other columns, so everything starts again. */
        chooseTopic(code) {
            if (code === this.topicCode || !topicOf(code)) return;
            this.topicCode = code;
            this.openChart = this.highlight = '';
            this.choiceLists = {};
            this.chosen = read(startOf(this.topic), this.topic);
            this.loadChoices();
        },

        async loadChoices() {
            const code = this.topicCode;
            try {
                const data = await requestJson(`${urls.choices}?${new URLSearchParams({ topic: code, ...account })}`);
                if (code === this.topicCode) this.choiceLists = data.choices;
            } catch (error) {
                window.showErrorModal(error.message, 'Reports');
            }
        },

        /* ------------------------------------------------ filters and columns */

        addFilter() {
            const field = this.topic.fields.find(item => item.type === 'choice');
            this.chosen.filters.push({ id: id(), field: field.code, op: 'is', value: '' });
        },
        chooseFilterField(filter, code) {
            if (code !== filter.field) Object.assign(filter, { field: code, op: RULES[this.field(code).type][0][0], value: '' });
        },
        removeFilter(filter) { this.chosen.filters = this.chosen.filters.filter(item => item.id !== filter.id); },

        toggleColumn(code) {
            const has = this.chosen.columns.includes(code);
            this.chosen.columns = has ? this.chosen.columns.filter(item => item !== code) : [...this.chosen.columns, code];
            this.highlight = has ? '' : code;
        },
        sortBy(code) {
            const now = this.chosen.sort;
            this.chosen.sort = { field: code, dir: now?.field === code && now.dir === 'asc' ? 'desc' : 'asc' };
        },

        /* -------------------------------------------------------------- charts */

        get chartOptions() { return chartChoices(this.topic); },
        kindOf(chart) { return CHART_KINDS[chart.kind]; },
        kindGroups: [...new Set(Object.values(CHART_KINDS).map(kind => kind.group))].map(name => ({ name, kinds: Object.entries(CHART_KINDS).filter(([, kind]) => kind.group === name).map(([code, kind]) => ({ code, ...kind })) })),
        get mayAddChart() { return this.chosen.charts.length < maxCharts; },
        chartName(chart) {
            if (chart.title.trim()) return chart.title;
            const { show } = this.chartOptions;
            return `${chart.show.map(code => show.find(([known]) => known === code)?.[1]).join(', ')} for each ${this.field(chart.by).label.toLowerCase()}`;
        },
        addChart() {
            if (!this.mayAddChart) return;
            const chart = { ...startOf(this.topic).charts[0], id: id() };
            this.chosen.charts.push(chart);
            this.openChart = chart.id;
        },
        changeChart(chart, change) { Object.assign(chart, fitChart({ ...chart, ...change }, this.topic)); },
        toggleMeasure(chart, code) {
            const has = chart.show.includes(code);
            if (has && chart.show.length === 1) return;
            const single = code === COUNT || chart.show.includes(COUNT) || chart.split || this.kindOf(chart).needs === 'one';
            const show = has ? chart.show.filter(item => item !== code) : (single ? [code] : [...chart.show, code]);
            // "Column and line" needs two amounts; with one left it becomes a column chart.
            this.changeChart(chart, { show, ...(chart.kind === 'combo' && (show.length < 2 || code === COUNT) ? { kind: 'column' } : {}) });
        },
        removeChart(chart) {
            this.chosen.charts = this.chosen.charts.filter(item => item.id !== chart.id);
            if (this.openChart === chart.id) this.openChart = '';
        },

        /* ---------------------------------------------------------------- drag */

        /** list is 'columns' or 'charts'; key is the column's code or the chart's id. */
        keysOf(list) { return this.chosen[list].map(item => item.id ?? item); },
        move(list, key, to) {
            const moved = moveTo(this.chosen[list], this.keysOf(list).indexOf(key), to);
            if (moved !== this.chosen[list]) this.chosen[list] = moved;
        },
        drag(event, list, key) {
            if (event.button > 0 || this.dragging) return;
            const box = event.currentTarget.closest('ol');
            this.dragging = key;
            if (list === 'columns') this.highlight = key;
            startDrag({
                event, others: () => [...box.querySelectorAll('[data-key]')].filter(item => item.dataset.key !== key),
                onMove: to => this.move(list, key, to),
                onEnd: () => { this.dragging = ''; },
            });
        },
        step(event, list, key, by) {
            this.move(list, key, this.keysOf(list).indexOf(key) + by);
            const handle = event.currentTarget;
            this.$nextTick(() => handle.focus());
        },

        /* ---------------------------------------------------- preview and save */

        definition() {
            const { columns, dateField, period, from, to, filters, group, totalsOnly, sort, charts } = this.chosen;
            const plain = object => JSON.parse(JSON.stringify(object));
            return {
                columns: plain(columns),
                date: period && dateField ? { field: dateField, period, from: period === 'between' ? from : '', to: period === 'between' ? to : '' } : null,
                filters: filters.map(({ field, op, value }) => ({ field, op, value: String(value).trim() })),
                group: group || null, totals_only: !!(group && totalsOnly), sort: plain(sort),
                charts: charts.map(({ title, kind, by, split, show }) => ({ title, kind, by, split: split || null, show: plain(show) })),
            };
        },

        later() {
            clearTimeout(timer);
            timer = setTimeout(() => this.preview(), PREVIEW_DELAY);
        },

        async preview() {
            request?.abort();
            const current = request = new AbortController();
            const definition = this.definition();
            // A filter that is still being filled in does not count yet.
            definition.filters = definition.filters.filter(filter => filter.value !== '');
            this.loading = true;
            try {
                const data = await requestJson(urls.preview, { method: 'POST', csrf, signal: current.signal, body: { ...account, topic: this.topicCode, definition } });
                if (request !== current) return;
                this.result = stamped(data);
                this.summary = data.summary;
                this.error = '';
            } catch (error) {
                if (request === current && error.name !== 'AbortError') this.error = error.message;
            } finally {
                if (request === current) this.loading = false;
            }
        },

        async save() {
            if (this.saving) return;
            this.saving = true;
            try {
                const data = await requestJson(urls.save, { method: isNew ? 'POST' : 'PUT', csrf,
                    body: { ...account, name: this.name, topic: this.topicCode, is_shared: this.shared, definition: this.definition() } });
                window.location.href = data.url;
            } catch (error) {
                this.saving = false;
                window.showErrorModal(error.message, 'Report not saved');
            }
        },
    };
}
