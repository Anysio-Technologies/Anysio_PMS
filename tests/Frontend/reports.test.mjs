import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dropIndex, moveTo } from '../../resources/js/drag-order.js';
import { CHART_KINDS, chartOption, shortNumber } from '../../resources/js/reports/chart-options.js';
import { reportCharts, reportTable } from '../../resources/js/reports/document.js';
import { chartChoices, fitChart, reportForm } from '../../resources/js/reports/form.js';

const field = (code, type, groups = false) => ({ code, label: `${code} label`, short: code, type, section: 'One', groups });
const topic = {
    code: 'invoices', name: 'Invoices', rowLabel: 'One row for each invoice', countLabel: 'Number of invoices', start: { columns: ['number'], date: { field: 'due', period: 'this' } },
    fields: [field('number', 'text'), field('due', 'date', true), field('amount', 'money'), field('paid', 'money'), field('property', 'choice', true), field('status', 'choice', true)],
};
const chart = extra => ({ title: '', kind: 'column', by: 'property', split: '', show: ['amount'], ...extra });
const form = (extra = {}) => {
    const page = reportForm({ topics: [topic], topicCode: 'invoices', report: { name: '', shared: false }, definition: null, urls: {}, csrf: '', account: {}, isNew: true, maxCharts: 2, ...extra });
    return Object.assign(page, { $nextTick: call => call() });
};

test('the server and the page know the same kinds of chart', () => {
    const php = readFileSync('app/Services/Reports/ReportDefinition.php', 'utf8').match(/const CHARTS = \[([\s\S]*?)\];/)[1];
    const server = Object.fromEntries([...php.matchAll(/'(\w+)' => '(\w*)'/g)].map(([, code, needs]) => [code, needs]));
    assert.deepEqual(server, Object.fromEntries(Object.entries(CHART_KINDS).map(([code, kind]) => [code, kind.needs])));
});

test('changing the kind of chart always leaves settings that can be drawn', () => {
    for (const kind of Object.keys(CHART_KINDS)) {
        const fitted = fitChart(chart({ kind, show: ['amount', 'paid'], split: 'property' }), topic);
        const { needs } = CHART_KINDS[fitted.kind];
        assert.notEqual(fitted.split, fitted.by);
        if (needs === 'split') assert.equal(fitted.split, 'status');
        if (needs === 'two') assert.equal(fitted.show.length, 2);
        if (needs === 'one') assert.deepEqual([fitted.show, fitted.split], [['amount'], '']);
    }
    assert.deepEqual(fitChart(chart({ kind: 'combo', show: ['count'] }), topic).show, ['amount', 'paid']);
    assert.equal(fitChart(chart({ kind: 'combo' }), { ...topic, fields: topic.fields.filter(item => item.code !== 'paid') }).kind, 'column');
    assert.deepEqual(chartChoices(topic).split.map(([code]) => code), ['property', 'status']);
});

test('every kind gives a drawing, and says so when it cannot', () => {
    const figures = (kind, data = [5, 0, 3]) => ({ kind, money: true, categories: ['A', 'B', 'C'], other: false, series: [{ name: 'Billed', colour: 0, data }, { name: 'Paid', colour: 1, data }] });
    for (const kind of Object.keys(CHART_KINDS)) assert.ok(chartOption(figures(kind), 400).series.length, kind);
    assert.match(chartOption(figures('pie', [5, -1, 3]), 400), /credit/);
    assert.match(chartOption(figures('donut', [0, 0, 0]), 400), /zero/);
    assert.match(chartOption({ ...figures('radar'), categories: ['A'] }, 400), /at least 3/);
    assert.deepEqual([26350, 950, 1200000].map(value => shortNumber(value, true)), ['26.35k', '950', '1.2m']);
});

test('columns are added, dragged into order and sent as short codes', () => {
    const page = form();
    ['number', 'amount', 'status'].forEach(code => page.toggleColumn(code));
    page.move('columns', 'status', 0);
    assert.deepEqual(page.chosen.columns, ['status', 'number', 'amount']);
    page.toggleColumn('number');
    page.addFilter();
    page.chosen.filters[0].value = ' Paid ';
    page.chosen.totalsOnly = true;
    const sent = page.definition();
    assert.deepEqual([sent.columns, sent.filters, sent.totals_only], [['status', 'amount'], [{ field: 'property', op: 'is', value: 'Paid' }], false]);
    assert.deepEqual(sent.date, { field: 'due', period: 'this', from: '', to: '' });
    page.chosen.period = '';
    assert.equal(page.definition().date, null);
});

test('charts stop at the limit and keep one amount', () => {
    const page = form();
    page.addChart();
    page.addChart();
    assert.equal(page.chosen.charts.length, 2);
    const [first] = page.chosen.charts;
    page.toggleMeasure(first, 'amount');
    assert.deepEqual(first.show, ['amount']);
    page.toggleMeasure(first, 'paid');
    page.toggleMeasure(first, 'count');
    assert.deepEqual(first.show, ['count']);
    assert.equal(page.chartName(first), 'Number of invoices for each property label');
});

test('dragging finds the new place and never loses an item', () => {
    assert.deepEqual(moveTo(['a', 'b', 'c'], 2, 0), ['c', 'a', 'b']);
    assert.deepEqual(moveTo(['a', 'b'], 0, 9).toSorted(), ['a', 'b']);
    assert.equal(typeof dropIndex, 'function');
});

test('the printed list repeats its headings and never runs text as code', () => {
    const html = reportTable({ columns: [{ label: 'Tenant' }, { label: 'Billed (RM)', right: true }], rows: [{ kind: 'group', label: 'A <b>' }, { kind: 'row', cells: ['<script>x</script>', '1.00'] }, { kind: 'total', cells: ['Total', '1.00'] }] });
    assert.match(html, /<thead style="display: table-header-group">/);
    assert.match(html, /colspan="2"/);
    assert.ok(html.includes('&lt;script&gt;') && !html.includes('<script>') && html.includes('A &lt;b&gt;'));
    assert.match(reportTable({ columns: [], rows: [] }), /No records/);
    assert.equal(reportCharts([]), '');
    assert.ok(reportCharts([{ title: '<i>', svg: '<svg></svg>' }]).includes('&lt;i&gt;'));
});
