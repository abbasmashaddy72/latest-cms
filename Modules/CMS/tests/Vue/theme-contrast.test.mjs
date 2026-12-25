import assert from 'node:assert/strict';
import { test } from 'node:test';
import { contrast, themeColorTokens } from '../../resources/assets/js/composables/themeContrast.js';

const primaries = ['#000000', '#ffffff', '#2563eb', '#fca5a5', '#facc15', '#601212', '#0f766e', '#ff00ff'];

test('CMS primary colors remain accessible in both modes', () => {
    for (const primary of primaries) {
        for (const dark of [false, true]) {
            const tokens = themeColorTokens(primary, dark);
            const surface = dark ? '#111b2d' : '#ffffff';
            const page = dark ? '#0c1424' : '#f8fafc';
            assert.ok(contrast(tokens.ink, surface) >= 4.48, `${primary} text in ${dark ? 'dark' : 'light'} mode`);
            assert.ok(contrast(tokens.icon, tokens.chipBackground) >= 4.48);
            assert.ok(contrast(tokens.primary, page) >= 2.98);
            assert.ok(contrast(tokens.onPrimary, tokens.primary) >= 4.5);
        }
    }
});

test('invalid colors use a safe known palette', () => {
    assert.deepEqual(themeColorTokens('inherit', true), themeColorTokens('#2563eb', true));
});
