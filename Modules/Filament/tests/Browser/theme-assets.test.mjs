import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import postcss from 'postcss';
import tailwindcss from '@tailwindcss/postcss';

const root = fileURLToPath(new URL('../../../../', import.meta.url));
const catalogue = JSON.parse(
    fs.readFileSync(path.join(root, 'Modules/Filament/resources/css/themes/catalogue.json'), 'utf8'),
);

test('every selectable appearance has compiled component styles, not an empty reference-only bundle', () => {
    const manifest = JSON.parse(fs.readFileSync(path.join(root, 'public/build/manifest.json'), 'utf8'));

    for (const [key, appearance] of Object.entries(catalogue)) {
        assert.ok(manifest[appearance.asset], `${key}: run npm run build first`);
        const css = fs.readFileSync(path.join(root, 'public/build', manifest[appearance.asset].file), 'utf8');
        const stylesheet = postcss.parse(css);
        let componentRules = 0;
        stylesheet.walkRules((rule) => {
            if (rule.selector.includes('.fi-')) componentRules++;
        });
        assert.ok(componentRules > 0, `${key}: missing Filament component styles`);
        assert.doesNotMatch(css, /@(?:apply|reference|theme)\b|<alpha-value>/, `${key}: uncompiled directives`);

        if (key !== 'kinetics') {
            assert.ok(!css.includes('--kinetics-canvas'), `${key}: another appearance leaked into this bundle`);
        }
    }
});

let compiledCompact;
function compactCss() {
    if (!compiledCompact) {
        const filename = path.join(root, 'Modules/Filament/resources/css/compact.css');
        compiledCompact = postcss([tailwindcss()])
            .process(fs.readFileSync(filename, 'utf8'), { from: filename })
            .then((result) => result.css);
    }
    return compiledCompact;
}

function assertCompactSizing(css) {
    const stylesheet = postcss.parse(css);
    let sizingRules = 0;
    let coarseTouchRules = 0;
    stylesheet.walkDecls((declaration) => {
        if (declaration.parent.type === 'atrule' && declaration.parent.name === 'property') {
            assert.equal(declaration.parent.params, '--tw-leading');
            assert.ok(['syntax', 'inherits'].includes(declaration.prop));
            return;
        }
        if (declaration.prop === '--tw-leading' && declaration.value === 'initial' && !declaration.important) {
            assert.equal(declaration.parent.selector, '*, ::before, ::after, ::backdrop');
            return;
        }
        assert.match(
            declaration.prop,
            /^(?:--tw-leading|font-size|line-height|padding(?:-.+)?|margin(?:-.+)?|gap|row-gap|column-gap|min-height|min-width)$/,
        );
        assert.equal(declaration.important, true);
        assert.ok(
            !declaration.value.includes('--kinetics-'),
            'shared sizing must not depend on appearance-specific tokens',
        );
        sizingRules++;
        if (['min-height', 'min-width'].includes(declaration.prop)) {
            let ancestor = declaration.parent;
            while (ancestor && ancestor.type !== 'atrule') ancestor = ancestor.parent;
            assert.equal(ancestor?.name, 'media');
            assert.equal(ancestor.params, '(pointer: coarse)');
            coarseTouchRules++;
        }
    });
    assert.ok(sizingRules > 0);
    assert.ok(coarseTouchRules > 0);
}

test('the compiled shared compact layer changes sizing without overriding theme colors, fonts or chrome', async () => {
    const css = await compactCss();
    assert.doesNotMatch(css, /@(?:apply|reference|theme)\b/);
    assertCompactSizing(css);
});

test('compact safety rejects color, font-family and sidebar geometry overrides after compilation', async () => {
    const css = await compactCss();
    for (const override of [
        'body { color: red !important; }',
        '.fi-sidebar { width: 300px !important; }',
        '.fi-input { font-family: serif !important; }',
    ]) {
        assert.throws(() => assertCompactSizing(css + override), assert.AssertionError);
    }
});
