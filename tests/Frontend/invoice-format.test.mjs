import assert from 'node:assert/strict';
import test from 'node:test';
import { invoiceFormat } from '../../resources/js/invoice-format.js';

const format = { url: '/invoices/1/format', current: 'a', options: [{ value: 'a', label: 'A' }, { value: 'b', label: 'B' }] };

function setup(response) {
    const calls = { opened: [], errors: [], requests: [] };
    globalThis.window = {
        openLeaseInvoiceDocument: (...args) => calls.opened.push(args),
        showErrorModal: (...args) => calls.errors.push(args),
        document: { querySelector: () => ({ content: 'token' }) },
    };
    globalThis.fetch = async (...args) => { calls.requests.push(args); return response; };
    const picker = invoiceFormat();
    picker.opening('/doc');
    picker.loaded({ url: '/doc', title: 'Invoice: 1', format });
    return { picker, ...calls };
}

test('choosing a format saves it and shows the invoice again', async () => {
    const { picker, opened, requests } = setup({ ok: true, status: 200, json: async () => ({}) });
    await picker.choose('a');
    assert.equal(requests.length, 0, 'The format in use is not saved again.');

    await picker.choose('b');
    assert.equal(requests[0][0], '/invoices/1/format');
    assert.deepEqual(JSON.parse(requests[0][1].body), { format: 'b' });
    assert.deepEqual(opened, [['/doc', 'Invoice: 1']]);
    assert.deepEqual([picker.current, picker.saved, picker.saving], ['b', true, false]);

    picker.opening('/doc');
    assert.equal(picker.formats.length, 2, 'The picker stays while the same invoice reloads.');
    picker.opening('/another');
    assert.deepEqual([picker.formats.length, picker.saved], [0, false]);
});

test('a refused change is explained and the old format stays chosen', async () => {
    const { picker, opened, errors } = setup({ ok: false, status: 422, json: async () => ({ message: 'Not allowed' }) });
    picker.chosen = ['b'];
    await picker.choose('b');
    assert.deepEqual(errors, [['Not allowed', 'Format not changed']]);
    assert.deepEqual([picker.chosen, picker.current, picker.saved, picker.saving, opened.length], [['a'], 'a', false, false, 0]);
});
