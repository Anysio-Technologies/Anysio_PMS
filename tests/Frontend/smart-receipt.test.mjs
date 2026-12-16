import test from 'node:test';
import assert from 'node:assert/strict';
import { smartReceipt } from '../../resources/js/smart-receipt.js';

/** The Smart Scan panel inside a Record Payment window for an invoice with RM2,000.00 left to pay. */
function panel({ receiptAmount, penalty = 0, fee = 0, useWallet = false, payFull = true }) {
    return Object.assign(smartReceipt(), {
        paymentData: { totalAmount: '2,000.00' }, useWallet, payFull,
        penaltyDetails: penalty ? { amount: penalty } : null,
        processingFeeDetails: fee ? { amount: fee } : null,
        receipt: { state: 'read', fill: { amount: receiptAmount }, printed: {},
            checks: [{ kind: 'amount', ok: false, text: 'server amount check' }, { ok: true, text: 'Paid on 04/12/2026.' }] },
    });
}

test('a receipt that includes the late penalty matches', () => {
    const view = panel({ receiptAmount: '2100.00', penalty: 100 });
    assert.deepEqual(view.shownChecks[0], { kind: 'amount', ok: true, text: 'Amount RM2,100.00 matches the invoice balance RM2,000.00 plus the late penalty RM100.00.' });
    assert.equal(view.shownChecks[1].text, 'Paid on 04/12/2026.');
    assert.equal(view.amountDiffers(), false);
});

test('a receipt for the balance only says the late penalty is missing', () => {
    const view = panel({ receiptAmount: '2000.00', penalty: 100 });
    assert.deepEqual(view.shownChecks[0], { kind: 'amount', ok: false, text: 'The receipt shows RM2,000.00: the invoice balance, without the late penalty RM100.00.' });
    assert.equal(view.amountDiffers(), true);
});

test('another amount is compared with the balance plus penalty and processing fee', () => {
    const view = panel({ receiptAmount: '50.00', penalty: 100, fee: 10 });
    assert.equal(view.shownChecks[0].ok, false);
    assert.equal(view.shownChecks[0].text, 'The receipt shows RM50.00, but the amount to collect is RM2,110.00: the invoice balance RM2,000.00 plus the late penalty RM100.00 and the processing fee RM10.00.');
});

test('without a penalty or fee the server check is shown as it is', () => {
    assert.equal(panel({ receiptAmount: '2000.00' }).shownChecks[0].text, 'server amount check');
    assert.equal(panel({ receiptAmount: '2000.00' }).amountDiffers(), false);
});

test('wallet payments and part payments keep the server check', () => {
    assert.equal(panel({ receiptAmount: '2100.00', penalty: 100, useWallet: true }).shownChecks[0].text, 'server amount check');
    assert.equal(panel({ receiptAmount: '2100.00', penalty: 100, payFull: false }).shownChecks[0].text, 'server amount check');
});
