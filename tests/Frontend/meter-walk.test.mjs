import test from 'node:test';
import assert from 'node:assert/strict';
import { dropIndex, moveTo } from '../../resources/js/drag-order.js';
import { walkOrder, moveItem, retryable, validReading } from '../../resources/js/meter-walk.js';

const memoryStorage = () => {
    const items = new Map();
    return { getItem: key => items.get(key) ?? null, setItem: (key, value) => items.set(key, String(value)), removeItem: key => items.delete(key) };
};
globalThis.window = { localStorage: memoryStorage(), sessionStorage: memoryStorage(), addEventListener() {}, showErrorModal: (message) => { globalThis.lastError = message; } };
const { utilityReadings } = await import('../../resources/js/utility-readings.js');

const hierarchy = [
    { key: 'property-a', level: 0, rowId: null }, { key: 'unit-1', level: 1, rowId: 'm1' }, { key: 'unit-2', level: 1, rowId: 'm2' }, { key: 'unit-3', level: 1, rowId: 'm3' },
    { key: 'property-b', level: 0, rowId: null }, { key: 'unit-4', level: 1, rowId: 'm4' },
];
const meter = (id, changes = {}) => ({ id, propertyId: 'a', billingMethod: 'metered', locked: false, roundOrder: null, location: 'Unit ' + id, label: id,
    previous: '100.000', previousDate: '2026-11-01', current: '', rate: '', revision: 'r-' + id, status: 'Not entered', tariff: null, ...changes });

test('walking order: saved order first, then the page order; other buildings, fixed and locked meters left out', () => {
    const rows = [meter('m1'), meter('m2', { roundOrder: 2 }), meter('m3', { roundOrder: 1 }), meter('m4', { propertyId: 'b' }),
        meter('m5', { billingMethod: 'fixed' }), meter('m6', { locked: true })];
    assert.deepEqual(walkOrder(rows, hierarchy, 'a'), ['m3', 'm2', 'm1']);
    assert.deepEqual(walkOrder(rows, hierarchy, 'b'), ['m4']);
});

test('moving a meter swaps it with its neighbour and stops at the ends', () => {
    assert.deepEqual(moveItem(['a', 'b', 'c'], 2, -1), ['a', 'c', 'b']);
    const list = ['a', 'b'];
    assert.equal(moveItem(list, 0, -1), list);
    assert.equal(moveItem(list, 1, 1), list);
});

test('dragging moves a meter straight to its new place, even from the top to the bottom', () => {
    assert.deepEqual(moveTo(['a', 'b', 'c', 'd'], 0, 3), ['b', 'c', 'd', 'a']);
    assert.deepEqual(moveTo(['a', 'b', 'c', 'd'], 3, 1), ['a', 'd', 'b', 'c']);
    const list = ['a', 'b'];
    assert.equal(moveTo(list, 1, 1), list);
    assert.equal(moveTo(list, 0, 5), list);
    // Middles of the other meters at 20, 60 and 100: the finger at 70 lands after the second one.
    assert.equal(dropIndex([20, 60, 100], 10), 0);
    assert.equal(dropIndex([20, 60, 100], 70), 2);
    assert.equal(dropIndex([20, 60, 100], 500), 3);
});

test('only no signal, busy or unavailable servers are tried again', () => {
    assert.equal(retryable(new TypeError('Failed to fetch')), true);
    for (const status of [429, 500, 503]) assert.equal(retryable({ status }), true);
    for (const status of [403, 404, 422]) assert.equal(retryable({ status }), false);
    assert.equal(validReading('1234.567'), true);
    assert.equal(validReading('12.3456'), false);
    assert.equal(validReading('abc'), false);
});

// Each test ends with nothing waiting, so no retry timer keeps the test run open.
const pages = [];
test.afterEach(() => { for (const page of pages.splice(0)) { page.walkQueue = []; page.walkPump(); } });
const settle = () => new Promise(resolve => setTimeout(resolve, 20));
const walkPage = (rows, responses, scope = 'u:mgr:2026-11:' + Math.random()) => {
    const calls = [];
    globalThis.fetch = async (url, request) => {
        calls.push({ url, body: request.body });
        const next = responses.shift() ?? { status: 410, body: { message: 'No more answers in this test.' } };
        if (next instanceof Error) throw next;
        return { ok: next.status < 400, status: next.status, json: async () => next.body };
    };
    const state = utilityReadings({ rows, hierarchy, readingDate: '2026-11-13', storage: memoryStorage(),
        smartScan: { enabled: true, available: true, url: '/scan', saveUrl: '/save', orderUrl: '/order', csrf: 't', managerId: 'mgr', month: '2026-11', scope } });
    state.$dispatch = () => {};
    state.init();
    pages.push(state);
    return { state, calls, scope };
};
const photo = name => new File(['meter'], name, { type: 'image/webp' });

test('a photo moves the walk on at once, is read in the background and a reading that passes the checks is saved', async () => {
    const { state, calls } = walkPage([meter('m1'), meter('m2')], [
        { status: 200, body: { id: 'scan-1', serviceId: 'm1', black: '0105', red: '250', value: '105.250', serial: '', photoUrl: '/p', cutUrl: '/c' } },
        { status: 200, body: { count: 1, rows: [meter('m1', { current: '105.250', status: 'Saved', revision: 'r-new', savedScan: { id: 'scan-1' } })] } },
    ]);
    state.chooseWalkBuilding('a');
    await state.startWalk();
    await state.walkPhoto(photo('m1.webp'));
    assert.equal(state.walkCurrent.id, 'm2', 'The next meter opens before the photo is read.');
    for (let i = 0; i < 10 && state.walkStateOf(state.rowsById.m1) !== 'saved'; i++) await settle();
    assert.deepEqual(calls.map(call => call.url), ['/scan', '/save']);
    const saved = JSON.parse(calls[1].body.get('readings'))[0];
    assert.equal(saved.current, '105.250');
    assert.equal(saved.scanId, 'scan-1', 'The photo is saved with the reading, so an empty meter number is filled in.');
    assert.equal(state.rowsById.m1.revision, 'r-new');
    assert.equal(state.walkStateOf(state.rowsById.m1), 'saved');
    assert.equal(state.isDirty(state.rowsById.m1), false);
});

test('a photo that needs a look is not saved; no signal keeps it for later; a refused photo is marked not read', async () => {
    const { state, calls } = walkPage([meter('m1'), meter('m2'), meter('m3')], [
        { status: 200, body: { id: 'scan-1', serviceId: 'm1', black: '00?5', red: '250', value: null, unclear: 'glare', photoUrl: '/p', cutUrl: '/c' } },
        new TypeError('Failed to fetch'),
        { status: 422, body: { message: 'This photo could not be read.' } },
    ]);
    state.chooseWalkBuilding('a');
    await state.startWalk();
    await state.walkPhoto(photo('m1.webp'));
    await state.walkPhoto(photo('m2.webp'));
    for (let i = 0; i < 10 && calls.length < 2; i++) await settle();
    await settle();
    assert.equal(state.walkStateOf(state.rowsById.m1), 'check');
    assert.equal(state.walkStateOf(state.rowsById.m2), 'waiting');
    assert.equal(state.walkQueue.length, 1, 'The photo waits to be sent again.');
    assert.ok(state.walkQueue[0].after > Date.now(), 'It is not sent again straight away.');
    await state.walkPhoto(photo('m3.webp'));
    for (let i = 0; i < 10 && state.walkStateOf(state.rowsById.m3) !== 'failed'; i++) await settle();
    assert.equal(state.walkStateOf(state.rowsById.m3), 'failed');
    assert.deepEqual(state.walkCheckRows.map(row => row.id), ['m1', 'm3']);
    assert.equal(calls.filter(call => call.url === '/save').length, 0);
});

test('a typed reading is kept on the phone until the server has it, then saved', async () => {
    const { state, calls, scope } = walkPage([meter('m1'), meter('m2')], [new TypeError('Failed to fetch')]);
    state.chooseWalkBuilding('a');
    await state.startWalk();
    state.walkTyped = '12.3456';
    state.walkType();
    assert.match(globalThis.lastError, /up to 3 decimals/);
    assert.equal(state.walkCurrent.id, 'm1');
    state.walkTyped = '123.456';
    state.walkType();
    assert.equal(state.walkCurrent.id, 'm2');
    await settle();
    assert.equal(calls.length, 1);
    assert.deepEqual(state.walkPendingTyped, { m1: '123.456' });
    assert.equal(state.walkStateOf(state.rowsById.m1), 'saving');
    assert.deepEqual(JSON.parse(window.localStorage.getItem('meter-walk:' + scope)).typed, { m1: '123.456' });

    // The page closes and opens again: the walk continues where it was and the typed reading is sent again.
    const reopened = walkPage([meter('m1'), meter('m2')], [{ status: 200, body: { count: 1, rows: [meter('m1', { current: '123.456', status: 'Saved' })] } }], scope);
    assert.equal(reopened.state.walkStep, 'walk');
    assert.equal(reopened.state.walkCurrent.id, 'm2');
    for (let i = 0; i < 10 && reopened.state.walkStateOf(reopened.state.rowsById.m1) !== 'saved'; i++) await settle();
    assert.equal(JSON.parse(reopened.calls[0].body.get('readings'))[0].current, '123.456');
    assert.deepEqual(JSON.parse(window.localStorage.getItem('meter-walk:' + scope)).typed, {});
});

test('Remove Photo clears the photo and its reading, keeps a typed one, and one photo is only ever in one row', async () => {
    const result = { id: 'scan-1', serviceId: 'm1', black: '0105', red: '250', value: '105.250', serial: '', photoUrl: '/p', cutUrl: '/c' };
    const { state, calls } = walkPage([meter('m1'), meter('m2')], [
        { status: 200, body: { message: 'Photo removed.' } }, { status: 500, body: { message: 'Busy' } }, { status: 200, body: {} }, { status: 200, body: {} }]);
    const { m1, m2 } = state.rowsById;
    state.applyScan(m1, result);
    assert.equal(await state.removePhoto(m1), true);
    assert.deepEqual([m1.current, m1.scanId, m1.scan, state.hasPhoto(m1), state.isDirty(m1)], ['', '', null, false, false]);
    assert.deepEqual(JSON.parse(calls[0].body), { management_user_id: 'mgr', utility_service_id: 'm1', month: '2026-11', saved: false });

    // Refused by the server: the photo stays, so it is not lost by mistake.
    state.applyScan(m1, result);
    m1.current = '106';
    assert.equal(await state.removePhoto(m1), false);
    assert.equal(m1.scanId, 'scan-1');
    assert.equal(await state.removePhoto(m1), true);
    assert.equal(m1.current, '106', 'A typed reading is kept.');

    // The same photo used in another row leaves the first one, which would otherwise block saving every reading.
    m1.current = '';
    state.applyScan(m1, result);
    state.applyScan(m2, result);
    assert.deepEqual([m1.scanId, m1.current, m2.scanId, m2.current], ['', '', 'scan-1', '105.250']);

    // A saved reading keeps its value; removing its photo asks first.
    Object.assign(m1, { current: '110.000', savedScan: { id: 'scan-9' } });
    m1.original = state.signature(m1);
    window.confirm = () => false;
    assert.equal(await state.removePhoto(m1), false);
    window.confirm = () => true;
    assert.equal(await state.removePhoto(m1), true);
    assert.deepEqual([m1.current, m1.savedScan, JSON.parse(calls.at(-1).body).saved], ['110.000', null, true]);
});

test('a meter someone saved first keeps that reading; one that only changed keeps the photo reading to check', async () => {
    const scan = id => ({ status: 200, body: { id: 'scan-' + id, serviceId: id, black: '0105', red: '250', value: '105.250', serial: '', photoUrl: '/p', cutUrl: '/c' } });
    const left = (id, reason, savedReading) => ({ count: 0, leftOut: [{ id, label: id, reason, saved: savedReading, typed: '105.250', same: false }] });
    const { state } = walkPage([meter('m1'), meter('m2')], [
        scan('m1'), { status: 200, body: { ...left('m1', 'saved', '104.000'), rows: [meter('m1', { current: '104.000', status: 'Saved', hasReading: true, revision: 'r-new' })] } },
    ]);
    state.chooseWalkBuilding('a');
    await state.startWalk();
    await state.walkPhoto(photo('m1.webp'));
    for (let i = 0; i < 10 && state.walkStateOf(state.rowsById.m1) !== 'check'; i++) await settle();
    assert.deepEqual([state.rowsById.m1.current, state.rowsById.m1.revision, state.isDirty(state.rowsById.m1)], ['104.000', 'r-new', false]);
    assert.match(state.walkMessage(state.rowsById.m1), /104\.000 was saved first/);
    // Discarding goes back to the reading received here, not to the one the page opened with.
    state.discardDraft();
    assert.deepEqual([state.rowsById.m1.current, state.rowsById.m1.revision], ['104.000', 'r-new']);

    const other = walkPage([meter('m1'), meter('m2')], [
        scan('m1'), { status: 200, body: { ...left('m1', 'changed', ''), rows: [meter('m1', { revision: 'r-new' })] } },
    ]).state;
    other.chooseWalkBuilding('a');
    await other.startWalk();
    await other.walkPhoto(photo('m1.webp'));
    for (let i = 0; i < 10 && other.walkStateOf(other.rowsById.m1) !== 'check'; i++) await settle();
    assert.deepEqual([other.rowsById.m1.current, other.rowsById.m1.scanId, other.rowsById.m1.revision], ['105.250', 'scan-m1', 'r-new']);
});
