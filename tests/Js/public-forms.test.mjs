import { test } from 'node:test';
import assert from 'node:assert/strict';
import { countLinks, firstError, formatCounter } from '../../resources/js/public/forms.js';

test('required fields report the first failing rule, empty optional values pass', () => {
    assert.equal(firstError('', 'required'), 'required');
    assert.equal(firstError('   ', 'required'), 'required');
    assert.equal(firstError('', 'email'), null);
    assert.equal(firstError('Nadia', 'required'), null);
});

test('email, length and link rules mirror the contact request', () => {
    assert.equal(firstError('not-an-email', 'required|email'), 'email');
    assert.equal(firstError('name@example.test', 'required|email'), null);
    assert.equal(firstError('short', 'required|links', { min: 10 }), null, 'min applies only when listed');
    assert.equal(firstError('short', 'required|min', { min: 10 }), 'min');
    assert.equal(firstError('x'.repeat(151), 'required', { max: 150 }), 'max');
    assert.equal(firstError('a https://a.test b www.b.test c http://c.test d https://d.test e www.e.test f https://f.test', 'required|links'), 'links');
    assert.equal(countLinks('https://a.test www.b.test http://c.test'), 3);
});

test('trimmed search terms need at least two characters', () => {
    assert.equal(firstError(' a ', 'required|min', { min: 2, trim: true }), 'min');
    assert.equal(firstError('', 'required|min', { min: 2, trim: true }), 'required');
    assert.equal(firstError('pos', 'required|min', { min: 2, trim: true }), null);
});

test('character counter uses locale digit grouping', () => {
    assert.equal(formatCounter(1234, 10000, 'id'), '1.234 / 10.000');
    assert.equal(formatCounter(1234, 10000, 'en'), '1,234 / 10,000');
});
