import test from 'node:test';
import assert from 'node:assert/strict';
import { invoiceStatement, statementTemplatePicker } from '../../resources/js/invoice-statement.js';
import { sampleStatement, statementRows } from '../../resources/js/statement-rows.js';

const endpoint = 'http://localhost/admin/invoices/statement';
const ok = data => ({ ok: true, json: async () => data });
const settle = () => new Promise(resolve => setImmediate(resolve));

const setup = (hasPlaces = true) => {
    globalThis.window = { location: { origin: 'http://localhost' } };
    globalThis.document = { activeElement: null };
    const state = invoiceStatement(endpoint, `${endpoint}/document`, hasPlaces);
    state.$nextTick = callback => callback();
    state.events = [];
    state.$dispatch = (name, detail) => state.events.push([name, detail]);
    return state;
};

const opened = async (hasPlaces = true) => {
    const state = setup(hasPlaces);
    globalThis.fetch = async () => ok({ html: 'all', from: '2026-01-01', to: '2026-12-23', places: [{ value: 'unit:u1', label: 'Unit 1' }] });
    state.openStatement();
    await settle();
    return state;
};

test('opening loads the usual period and the places, and closing returns the focus', async () => {
    const state = setup();
    let url, focused = false;
    globalThis.document.activeElement = { focus: () => { focused = true; } };
    globalThis.fetch = async requested => { url = requested; return ok({ html: 'all', from: '2026-01-01', to: '2026-12-23', places: [{ value: 'unit:u1', label: 'Unit 1' }] }); };
    state.openStatement();
    await settle();
    assert.equal(url, `${endpoint}?statement_places=1`);
    assert.deepEqual([state.html, state.filters.from, state.filters.to, state.places.length], ['all', '2026-01-01', '2026-12-23', 1]);
    state.closeStatement();
    assert.equal(focused, true);
    assert.equal(state.html, '');
});

test('choosing a unit loads it once and allows printing', async () => {
    const state = await opened();
    const urls = [];
    globalThis.fetch = async url => { urls.push(url); return ok({ html: 'unit', from: '2026-01-01', to: '2026-12-23' }); };
    state.applyFilters();
    assert.equal(urls.length, 0);
    assert.equal(state.canPrint, false);
    state.filters.place = 'unit:u1';
    await state.applyFilters();
    state.applyFilters();
    assert.deepEqual(urls, [`${endpoint}?statement_from=2026-01-01&statement_to=2026-12-23&statement_place=unit%3Au1&statement_payer=`]);
    assert.equal(state.html, 'unit');
    assert.equal(state.canPrint, true);
    assert.equal((await opened(false)).canPrint, true);
});

test('an older answer never replaces a newer one', async () => {
    const state = await opened();
    const pending = [];
    globalThis.fetch = () => new Promise(resolve => pending.push(resolve));
    const old = state.load(`${endpoint}?statement_page=1`);
    const current = state.load(`${endpoint}?statement_page=2`);
    pending[1](ok({ html: 'page two' }));
    await current;
    pending[0](ok({ html: 'stale' }));
    await old;
    assert.equal(state.html, 'page two');
    assert.equal(state.statementLoading, false);
});

test('failures keep the rows and say what to fix', async () => {
    const state = await opened();
    globalThis.fetch = async () => ({ ok: false, status: 422, json: async () => ({ message: 'x', errors: { statement_to: ['The From date must be on or before the To date.'] } }) });
    await state.load(endpoint);
    assert.equal(state.error, 'The From date must be on or before the To date.');
    assert.equal(state.html, 'all');
    globalThis.fetch = async () => ({ ok: false, status: 500, json: async () => ({ message: 'SQL error' }) });
    await state.load(`${endpoint}?statement_page=2`);
    assert.match(state.error, /Unable to load/);
    assert.equal(state.canPrint, false);
});

test('page links stay in the window and other links are left alone', () => {
    const state = setup();
    let loaded, prevented = 0;
    state.load = url => { loaded = url; };
    const click = link => state.navigate({ preventDefault: () => { prevented += 1; }, target: { closest: () => link } });
    click({ href: `${endpoint}?statement_page=2` });
    assert.equal(loaded, `${endpoint}?statement_page=2`);
    click(null);
    assert.equal(prevented, 1);
});

test('printed lines start with the balance brought forward, end with the total and escape text', () => {
    const html = statementRows({ ...sampleStatement, rows: [{ ...sampleStatement.rows[0], description: '<b>Fee</b>' }] });
    assert.equal(html.match(/<tr>/g).length, 3);
    assert.ok(html.indexOf('BALANCE B/F') < html.indexOf('&lt;b&gt;Fee') && html.indexOf('&lt;b&gt;Fee') < html.indexOf('TOTAL'));
    assert.ok(!html.includes('<b>Fee'));
});

test('the template picker only follows the statement that is open and hides for other documents', () => {
    const picker = statementTemplatePicker();
    const chosen = [];
    const loaded = (requestId, current) => picker.loaded({ requestId, current, templates: [{ value: 'a' }, { value: 'b' }], choose: id => chosen.push(id) });
    picker.opening('statement-document-1');
    loaded('statement-document-1', 'a');
    picker.choose('a');
    picker.choose('b');
    assert.deepEqual(chosen, ['b']);
    picker.opening('statement-document-2');
    assert.equal(picker.templates.length, 2);
    loaded('statement-document-1', 'b');
    assert.equal(picker.current, 'a');
    picker.opening('invoice-document-1');
    assert.equal(picker.templates.length, 0);
    loaded('statement-document-2', 'b');
    assert.equal(picker.templates.length, 0);
});
