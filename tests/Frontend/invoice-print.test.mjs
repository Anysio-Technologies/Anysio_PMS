import assert from 'node:assert/strict';
import test from 'node:test';
import { invoicePrint } from '../../resources/js/invoice-print.js';
import { pageParts } from '../../resources/js/document-pdf/page-cuts.js';
import { safeFileName, uniqueFileNames } from '../../resources/js/document-pdf/file-names.js';

const invoice = id => ({ id, invoice_no: `INV-${id}`, billed_to: 'Tan' });

function setup({ ids = ['1', '2', '3'], available = ids, broken = [] } = {}) {
    const calls = { batches: [], files: [], saved: [], errors: [], destroyed: 0 };
    globalThis.window = {
        addEventListener() {}, removeEventListener() {},
        fillDocumentTemplate: (type, template, variables) => `${template}:${variables.id}`,
        showErrorModal: (...args) => calls.errors.push(args),
    };
    globalThis.document = { querySelector: () => ({ content: 'token' }) };
    const reply = data => ({ ok: true, status: 200, json: async () => data });
    globalThis.fetch = async (url, options) => {
        if (url.startsWith('/list')) return reply({ invoices: ids.map(invoice), total: ids.length, without_format: 0 });
        const batch = JSON.parse(options.body).ids;
        calls.batches.push(batch);
        return reply({ templates: { t: 'T' }, documents: batch.filter(id => available.includes(id)).map(id => ({ id, template: 't', variables: { id }, items: [] })) });
    };
    const print = invoicePrint({ listUrl: '/list', documentsUrl: '/documents', batchSize: 2 }, {
        save: (blob, name) => calls.saved.push(name),
        loadTools: async () => ({
            createPdfRenderer: () => ({
                render: async content => {
                    calls.onRender?.();
                    if (broken.some(id => content.endsWith(`:${id}`))) throw new Error('broken');
                    return { file: content, missingPictures: 0 };
                },
                destroy: () => calls.destroyed++,
            }),
            createZip: () => ({ add: name => calls.files.push(name), finish: () => 'zip' }),
        }),
    });
    return { print, calls };
}

test('removed invoices are not requested or put in the zip', async () => {
    const { print, calls } = setup({ ids: ['1', '2', '3', '4'] });
    await print.open();
    print.remove('2');
    print.filters = { from: '2026-11-01', to: '2026-11-30' };
    await print.applyFilters();
    assert.equal(print.chosen.length, 3, 'An invoice stays removed when the dates change.');
    await print.download();
    assert.deepEqual(calls.batches, [['1', '3'], ['4']]);
    assert.deepEqual(calls.files, ['INV-1 Tan.pdf', 'INV-3 Tan.pdf', 'INV-4 Tan.pdf']);
    assert.deepEqual(calls.saved, ['Invoices 01-11-2026 to 30-11-2026.zip']);
    assert.equal(calls.errors.length, 0);
    assert.equal(print.downloading, false);
});

test('an invoice that is missing or cannot be made is named, never left out silently', async () => {
    const { print, calls } = setup({ available: ['1', '3'], broken: ['3'] });
    const log = console.error;
    console.error = () => {};
    await print.open();
    await print.download();
    console.error = log;
    assert.deepEqual(calls.files, ['INV-1 Tan.pdf']);
    assert.equal(calls.saved.length, 1);
    assert.match(calls.errors[0][0], /^2 of 3 invoices are not in the zip: INV-2, INV-3\./);
});

test('stopping downloads nothing and shows no error', async () => {
    const { print, calls } = setup();
    await print.open();
    calls.onRender = () => print.stop();
    await print.download();
    assert.deepEqual([calls.saved, calls.errors, calls.destroyed, print.downloading], [[], [], 1, false]);
});

test('pages are cut between rows, and a row taller than a page is still cut', () => {
    assert.deepEqual(pageParts(0, 100, 100, []), [{ top: 0, bottom: 100 }]);
    assert.deepEqual(pageParts(0, 150, 100, [{ top: 90, bottom: 110 }, { top: 85, bottom: 95 }]),
        [{ top: 0, bottom: 85 }, { top: 85, bottom: 150 }]);
    assert.deepEqual(pageParts(0, 250, 100, [{ top: 0, bottom: 250 }]),
        [{ top: 0, bottom: 100 }, { top: 100, bottom: 200 }, { top: 200, bottom: 250 }]);
});

test('file names are safe and never repeated', () => {
    assert.equal(safeFileName('INV/1: "Tan"..'), 'INV-1- -Tan-');
    const name = uniqueFileNames();
    assert.deepEqual([name('INV-1', 'pdf'), name('inv-1', 'pdf'), name('', 'pdf')], ['INV-1.pdf', 'inv-1 (2).pdf', 'document.pdf']);
});
