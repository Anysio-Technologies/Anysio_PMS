import test from 'node:test';
import assert from 'node:assert/strict';
import { paymentReminders, ulid } from '../../resources/js/payment-reminders.js';

const draft = (id, language = 'en') => ({ lease_id: id, tenant: id, language, balance: 100, messages: { en: `en ${id}`, zh: `zh ${id}`, ms: `ms ${id}` } });
const setup = (responses = {}) => {
    const calls = [], events = [], errors = [];
    let reloads = 0;
    globalThis.window = { showErrorModal: message => errors.push(message), location: { reload: () => { reloads++; } } };
    globalThis.fetch = async (url, options) => {
        calls.push({ url, body: options.body && JSON.parse(options.body) });
        const { status = 200, ...data } = responses[url] ?? {};
        return { ok: status < 400, status, json: async () => data };
    };
    const state = Object.defineProperties({}, Object.getOwnPropertyDescriptors(paymentReminders({
        preselected: ['a'], sendable: ['a', 'b'], stages: ['early'], csrf: 'token',
        templates: { early: { en: 'mine' } }, standardTemplates: { early: { en: 'standard' } },
        urls: { drafts: '/drafts', send: '/send' },
    })));
    state.$dispatch = (name, detail) => events.push([name, detail]);
    return { state, calls, events, errors, reloads: () => reloads };
};

test('reviewing loads drafts and sends nothing', async () => {
    const { state, calls, events } = setup({ '/drafts': { drafts: [draft('a', 'zh')] } });
    await state.review();
    assert.deepEqual(calls.map(call => call.url), ['/drafts']);
    assert.deepEqual(calls[0].body, { lease_ids: ['a'] });
    assert.equal(state.drafts[0].message, 'zh a');
    assert.deepEqual(events, [['open-modal', 'review-reminders']]);
});

test('switching language keeps the words already typed', async () => {
    const { state } = setup({ '/drafts': { drafts: [draft('a')] } });
    await state.review();
    state.drafts[0].message = 'my words';
    state.setLanguage(state.drafts[0], 'ms');
    assert.equal(state.drafts[0].message, 'ms a');
    state.setLanguage(state.drafts[0], 'en');
    assert.equal(state.drafts[0].message, 'my words');
});

test('sends exactly the reviewed drafts, once, then reloads', async () => {
    const { state, calls, reloads } = setup({ '/drafts': { drafts: [draft('a'), draft('b')] } });
    state.toggleAll();
    await state.review();
    state.remove(state.drafts[1]);
    state.drafts[0].message = 'edited';
    await Promise.all([state.send(), state.send()]);
    const sends = calls.filter(call => call.url === '/send');
    assert.equal(sends.length, 1);
    assert.deepEqual(sends[0].body.reminders, [{ lease_id: 'a', language: 'en', balance: 100, message: 'edited' }]);
    assert.match(sends[0].body.batch_id, /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/);
    assert.equal(reloads(), 1);
});

test('a retry after a failure keeps the same batch', async () => {
    const responses = { '/drafts': { drafts: [draft('a')] }, '/send': { status: 422, errors: { x: ['Check it.'] } } };
    const { state, calls, errors, reloads } = setup(responses);
    await state.review();
    await state.send();
    assert.deepEqual(errors, ['Check it.']);
    assert.equal(state.sending, false);
    assert.equal(reloads(), 0);
    delete responses['/send'];
    await state.send();
    const batches = calls.filter(call => call.url === '/send').map(call => call.body.batch_id);
    assert.equal(batches.length, 2);
    assert.equal(batches[0], batches[1]);
});

test('an empty message blocks sending and removing everyone closes the review', async () => {
    const { state, calls, events } = setup({ '/drafts': { drafts: [draft('a')] } });
    await state.review();
    state.drafts[0].message = '  ';
    await state.send();
    assert.equal(calls.length, 1);
    state.remove(state.drafts[0]);
    assert.deepEqual(events.at(-1), ['close-modal', 'review-reminders']);
    assert.deepEqual(state.selected, []);
});

test('tick all, standard wording and ULIDs', () => {
    const { state } = setup();
    state.toggleAll();
    assert.deepEqual(state.selected, ['a', 'b']);
    state.toggleAll();
    assert.deepEqual(state.selected, []);
    state.resetTemplate();
    assert.equal(state.templates.early.en, 'standard');
    assert.equal(ulid(0, () => 0), '0'.repeat(26));
});
