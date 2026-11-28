import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizeNumber, numberInputError } from '../../resources/js/number-inputs.js';

test('keeps decimal commas usable without changing integer separators', () => {
    assert.equal(normalizeNumber(' 25,5 ', true), '25.5');
    assert.equal(normalizeNumber('2500000.00'), '2500000.00');
    assert.equal(normalizeNumber('1.000'), '1.000');
    assert.equal(normalizeNumber('1,000'), '1,000');
    assert.equal(normalizeNumber('12abc', true), '12abc');
});

test('distinguishes empty optional and required values', () => {
    assert.equal(numberInputError(''), '');
    assert.ok(numberInputError(' ', { required: true }));
    assert.equal(numberInputError('0', { required: true, min: '0' }), '');
});

test('rejects partial numbers, grouped values and scientific notation', () => {
    for (const value of ['abc', '12abc', '1e3', '1 000', '1.000.000', '1,000', 'Infinity', 'NaN', '1.']) {
        assert.ok(numberInputError(value, { step: '0.01' }), value);
    }
});

test('checks whole numbers, negative values and bounds', () => {
    assert.equal(numberInputError('12', { min: '1', max: '36' }), '');
    for (const value of ['0', '-1', '37', '1.5']) assert.ok(numberInputError(value, { min: '1', max: '36' }), value);
    assert.equal(numberInputError('999999999999', { max: '999999999999' }), '');
    assert.ok(numberInputError('1000000000000', { max: '999999999999' }));
    assert.ok(numberInputError('9007199254740992'));
});

test('accepts decimal readings and enforces their precision and previous reading', () => {
    const options = { min: '123.45', max: '9999999', step: '0.01' };
    assert.equal(numberInputError('123.45', options), '');
    assert.equal(numberInputError('123.46', options), '');
    assert.equal(numberInputError('9999999', options), '');
    assert.ok(numberInputError('123.44', options));
    assert.ok(numberInputError('123.456', options));
    assert.ok(numberInputError('10000000', options));
});

test('retains the half-percent settings and tenths of square metres', () => {
    assert.equal(numberInputError('2.5', { min: '0', max: '100', step: '0.5' }), '');
    assert.ok(numberInputError('2.3', { min: '0', max: '100', step: '0.5' }));
    assert.equal(numberInputError('25.5', { min: '0', step: '0.1' }), '');
    assert.ok(numberInputError('25.55', { min: '0', step: '0.1' }));
});
