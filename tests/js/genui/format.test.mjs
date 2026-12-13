// Run: npm run test:genui   (node's built-in test runner, no extra deps)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { makeFormatter, deltaTone } from '../../../resources/js/genui/format.js';

const fmt = makeFormatter({ locale: 'en', currency: 'BHD' });
const money = { type: 'money', precision: 3 };

test('money keeps three decimals and never rounds the stored string away', () => {
    assert.equal(fmt.value('33740.900', 'auto', money), '33,740.900');
    assert.equal(fmt.value('0.005', 'money'), '0.005');
    assert.equal(fmt.value('-1250.5', 'auto', money), '-1,250.500');
});

test('nulls render as a dash, not zero', () => {
    assert.equal(fmt.value(null, 'auto', money), '—');
    assert.equal(fmt.value('', 'integer'), '—');
});

test('percent is on a 0–100 scale', () => {
    assert.equal(fmt.value('61.9', 'auto', { type: 'percent' }), '61.9%');
    assert.equal(fmt.value(100, 'percent'), '100%');
});

test('compact money for axes, full figures under ten thousand', () => {
    assert.equal(fmt.value(9500, 'money_compact'), '9,500');
    assert.equal(fmt.value(1250000, 'money_compact'), '1.3M');
});

test('dates and months', () => {
    assert.equal(fmt.value('2026-12-31', 'auto', { type: 'date' }), 'Dec 31, 2026');
    assert.equal(fmt.value('2026-03', 'date'), 'Mar 2026');
    assert.equal(fmt.value('not a date', 'date'), 'not a date');
});

test('units: currency for money, nothing for counts', () => {
    assert.equal(fmt.unit('auto', money), 'BHD');
    assert.equal(fmt.unit('auto', { type: 'integer' }), '');
});

test('Arabic locale keeps Latin digits', () => {
    const ar = makeFormatter({ locale: 'ar' });
    assert.match(ar.value('1234.5', 'money'), /^1[,٬]234[.٫]500$/);
    assert.equal(ar.value(true, 'boolean'), 'نعم');
});

test('delta tone follows the rule', () => {
    assert.equal(deltaTone(5, 'higher_is_better'), 'positive');
    assert.equal(deltaTone(5, 'lower_is_better'), 'negative');
    assert.equal(deltaTone(-2, 'lower_is_better'), 'positive');
    assert.equal(deltaTone(0), 'neutral');
    assert.equal(deltaTone(3, 'neutral'), 'neutral');
});
