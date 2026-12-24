import test from 'node:test';
import assert from 'node:assert/strict';
import { reminderStore } from '../../resources/js/reminders.js';

function setup() {
    const values = new Map();
    const storage = { getItem: key => values.get(key) ?? null, setItem: (key, value) => values.set(key, value) };
    const timers = { queue: [], setTimeout(fn) { this.queue.push(fn); return this.queue.length; }, clearTimeout() {} };
    const page = (loginKey = 'login-one') => {
        timers.queue = [];
        const store = reminderStore({ loginKey, userId: 'user-1', delay: 3000 }, storage, timers);
        store.init();
        return store;
    };
    const settle = () => { const first = timers.queue.shift(); first?.(); };
    return { page, settle };
}

test('only one card opens by itself, after the delay, most important first', () => {
    const { page, settle } = setup();
    const store = page();
    store.set('notifications', true, { title: 'Turn on alerts' });
    store.set('advance-payment', true, { title: 'Pay ahead' });
    assert.equal(store.current, null);
    settle();
    assert.equal(store.current, 'advance-payment');
    assert.deepEqual(store.list.map(item => item.id), ['advance-payment', 'notifications']);
    assert.equal(store.count, 2);
});

test('Later keeps the reminder in the menu and does not open another card on this page', () => {
    const { page, settle } = setup();
    const store = page();
    store.set('advance-payment', true);
    store.set('passkey', true);
    settle();
    store.putOff();
    assert.equal(store.current, null);
    assert.equal(store.hint, true);
    assert.equal(store.count, 2);
    store.set('install-app', true);
    assert.equal(store.current, null);
});

test('a put-off reminder stays quiet for this login, then returns on the next login', () => {
    const { page, settle } = setup();
    let store = page();
    store.set('advance-payment', true); store.set('notifications', true);
    settle(); store.putOff('advance-payment');

    store = page();
    store.set('advance-payment', true); store.set('notifications', true);
    settle();
    assert.equal(store.current, 'notifications');

    store = page('login-two');
    store.set('advance-payment', true);
    settle();
    assert.equal(store.current, 'advance-payment');
});

test('the menu reopens a put-off card and finished reminders leave the menu', () => {
    const { page, settle } = setup();
    const store = page();
    store.set('notifications', true);
    settle(); store.putOff();
    store.toggleMenu();
    store.open('notifications');
    assert.equal(store.current, 'notifications');
    assert.equal(store.menuOpen, false);
    store.set('notifications', false);
    assert.equal(store.current, null);
    assert.equal(store.count, 0);
});

test('unknown reminder names are ignored', () => {
    const { page } = setup();
    const store = page();
    store.set('something-else', true);
    assert.equal(store.count, 0);
});

test('reporting the same state again changes nothing', () => {
    const { page } = setup();
    const store = page();
    store.set('notifications', true, { title: 'Turn on alerts', summary: 'x' });
    const items = store.items;
    store.set('notifications', true, { title: 'Turn on alerts', summary: 'x' });
    store.set('passkey', false);
    assert.equal(store.items, items);
});
