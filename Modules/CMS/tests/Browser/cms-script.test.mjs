import test from 'node:test';
import assert from 'node:assert/strict';
import { safeUrl, safeIcon, grid } from '../../resources/assets/js/composables/website.js';
test('URLs reject executable and protocol-relative values', () => {
    for (const value of ['javascript:alert(1)', '//hostile.test', 'data:text/html,bad'])
        assert.equal(safeUrl(value), '#');
    for (const value of ['/', '/contact', 'https://example.test', 'mailto:team@example.test'])
        assert.equal(safeUrl(value), value);
});
test('icons and column classes use bounded identifiers', () => {
    assert.equal(safeIcon('ri-car-line'), 'ri-car-line');
    assert.equal(safeIcon('x" onclick="bad'), 'ri-shield-check-line');
    assert.equal(grid(3), 'md:grid-cols-3');
    assert.equal(grid('bad'), 'md:grid-cols-3');
});
