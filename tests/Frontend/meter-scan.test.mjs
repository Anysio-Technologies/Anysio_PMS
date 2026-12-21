import test from 'node:test';
import assert from 'node:assert/strict';
import { meterValue, usageCheck, suggestion } from '../../resources/js/meter-scan.js';

test('meter value drops leading zeros and keeps three decimals', () => {
    assert.equal(meterValue('0114', '697'), '114.697');
    assert.equal(meterValue('0000', '267'), '0.267');
    assert.equal(meterValue('16011', '76'), '16011.760');
    assert.equal(meterValue('0328', '7110'), '328.711');
});

test('meter value follows the account reading format', () => {
    const lastThree = { whole_digits: 3, decimals: 0 };
    assert.equal(meterValue('1234', '902', lastThree), '234');
    assert.equal(meterValue('1034', '902', lastThree), '34');
    assert.equal(meterValue('1234', '902', { whole_digits: null, decimals: 1 }), '1234.9');
    assert.equal(meterValue('1234', '902', { whole_digits: null, decimals: 3 }), '1234.902');
    // A hidden digit outside the kept digits is not filled from the previous reading.
    assert.equal(suggestion('1?34', '902', '230', { whole_digits: 3, decimals: 0 }), '234');
    assert.equal(suggestion('1234', '9?2', '230', { whole_digits: 3, decimals: 0 }), null);
});

test('usage check flags lower and unusually high readings', () => {
    assert.equal(usageCheck('385.293', '365.402', '405.610').kind, 'ok');
    assert.equal(usageCheck('385.293', '365.402', '380.000').kind, 'lower');
    assert.equal(usageCheck('385.293', '365.402', '385.293').kind, 'same');
    assert.equal(usageCheck('826.904', '806.775', '928.100').kind, 'high');
    assert.equal(usageCheck('10', '', '150').kind, 'high');
    assert.equal(usageCheck('', '', '150').kind, '');
});

test('a hidden digit is suggested from the previous reading', () => {
    assert.equal(suggestion('0?14', '697', '103.884'), '114.697');
    assert.equal(suggestion('?769', '610', '760.002'), '769.610');
    assert.equal(suggestion('0328', '7??', '320'), null);
    assert.equal(suggestion('0??7', '583', '110.5'), '117.583');
    assert.equal(suggestion('0?14', '697?', '103.884'), '114.697');
});
