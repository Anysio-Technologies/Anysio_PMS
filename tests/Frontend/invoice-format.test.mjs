import assert from 'node:assert/strict';
import test from 'node:test';
import { invoiceFormat } from '../../resources/js/invoice-format.js';

const format = { url: '/invoices/1/format', saved: 'a', selected: 'a', options: [{ value: 'a', label: 'A' }, { value: 'b', label: 'B' }] };

function setup(response) {
    const opened = [];
    const errors = [];
    const requests = [];
    globalThis.window = {
        openLeaseInvoiceDocument: (...args) => opened.push(args),
        showErrorModal: (...args) => errors.push(args),
        document: { querySelector: () => ({ content: 'token' }) },
    };
    globalThis.fetch = async (...args) => { requests.push(args); return response; };
    const picker = invoiceFormat();
    picker.opening('/doc');
    picker.loaded({ url: '/doc', title: 'Invoice: 1', format });
    return { picker, opened, errors, requests };
}

test('choosing previews the format and saving keeps it', async () => {
    const { picker, opened, requests } = setup({ ok: true, status: 200, json: async () => ({ message: 'Saved' }) });
    assert.equal(picker.changed, false);
    await picker.save();
    assert.equal(requests.length, 0);

    picker.choose('b');
    assert.deepEqual(opened, [['/doc', 'Invoice: 1', 'b']]);
    picker.opening('/doc');
    assert.equal(picker.formats.length, 2, 'The picker stays while the same invoice reloads.');
    await picker.save();
    assert.deepEqual(JSON.parse(requests[0][1].body), { format: 'b' });
    assert.equal(picker.changed, false);
    assert.equal(picker.message, 'Saved');

    picker.opening('/another');
    assert.equal(picker.formats.length, 0);
});

test('a refused change is explained and not kept', async () => {
    const { picker, errors } = setup({ ok: false, status: 422, json: async () => ({ message: 'Not allowed' }) });
    picker.choose('b');
    await picker.save();
    assert.deepEqual(errors, [['Not allowed', 'Format not changed']]);
    assert.equal(picker.saved, 'a');
    assert.equal(picker.saving, false);
});
