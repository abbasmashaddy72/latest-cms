import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { parse, compileTemplate, babelParse } from '@vue/compiler-sfc';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { useText } from '../../resources/assets/js/composables/website.js';

const translations = JSON.parse(
    execFileSync(
        'php',
        [
            '-r',
            'echo json_encode(array_replace((require $argv[1])["website"], (require $argv[2])["website"], (require $argv[3])["website"], (require $argv[4])["website"]), JSON_THROW_ON_ERROR);',
            path.resolve('Modules/CMS/lang/en/labels.php'),
            path.resolve('Modules/CMS/lang/en/actions.php'),
            path.resolve('Modules/CMS/lang/en/messages.php'),
            path.resolve('Modules/CMS/lang/en/navigations.php'),
        ],
        { encoding: 'utf8' },
    ),
);
const walk = (node, visit) => {
    if (!node || typeof node !== 'object') return;
    if (typeof node.type === 'string') visit(node);
    for (const value of Object.values(node)) {
        if (Array.isArray(value)) value.forEach((entry) => walk(entry, visit));
        else if (value && typeof value === 'object') walk(value, visit);
    }
};
const finiteKeys = (node) => {
    if (node?.type === 'StringLiteral') return [node.value];
    if (node?.type === 'ConditionalExpression') return [...finiteKeys(node.consequent), ...finiteKeys(node.alternate)];
    throw new Error('Unreviewed dynamic CMS useText expression: ' + node?.type);
};
const files = (directory) =>
    fs
        .readdirSync(directory, { withFileTypes: true })
        .flatMap((entry) =>
            entry.isDirectory() ? files(path.join(directory, entry.name)) : [path.join(directory, entry.name)],
        );

test('all CMS Vue and composable translation calls resolve, including conditional branches', () => {
    let calls = 0;
    const keys = new Set();
    for (const file of files('Modules/CMS/resources/assets/js').filter((file) => /\.(vue|js)$/.test(file))) {
        const source = fs.readFileSync(file, 'utf8');
        let parts = [source];
        if (file.endsWith('.vue')) {
            const { descriptor, errors } = parse(source, { filename: file });
            assert.deepEqual(errors, [], file);
            parts = [descriptor.script?.content, descriptor.scriptSetup?.content].filter(Boolean);
            if (descriptor.template) {
                const result = compileTemplate({
                    source: descriptor.template.content,
                    filename: file,
                    id: 'translation-audit',
                });
                assert.deepEqual(result.errors, [], file);
                parts.push(result.code);
            }
        }
        for (const part of parts) {
            walk(babelParse(part, { sourceType: 'module' }), (node) => {
                if (node.type !== 'CallExpression') return;
                const callee = node.callee;
                if (
                    !(callee.type === 'Identifier' && callee.name === 't') &&
                    !(
                        callee.type === 'MemberExpression' &&
                        ['_ctx', '$setup'].includes(callee.object?.name) &&
                        callee.property?.name === 't'
                    )
                )
                    return;
                calls++;
                for (const key of finiteKeys(node.arguments[0])) {
                    assert.equal(typeof translations[key], 'string', `${file}: missing cms::labels.website.${key}`);
                    assert.ok(translations[key].trim(), `${file}: empty cms::labels.website.${key}`);
                    keys.add(key);
                }
            });
        }
    }
    assert.ok(calls > 50);
    assert.ok(keys.has('verification_retry'));
    assert.ok(keys.has('form_session_expired'));
    console.log(`Audited ${calls} CMS frontend translation calls and ${keys.size} distinct keys`);
});

test('public Vue translation helper displays reviewed English and replaces named placeholders', async () => {
    const component = {
        setup() {
            const t = useText();
            return () =>
                h('p', [t('choose_option'), ' | ', t('star_rating', { rating: 4 }), ' | ', t('form_session_expired')]);
        },
    };
    const html = await renderToString(createSSRApp(component).provide('website', { site: { translations } }));
    assert.match(html, /Choose an option/);
    assert.match(html, /4 out of 5 stars/);
    assert.match(html, /Your session expired\. Refresh this page before submitting again\./);
    assert.doesNotMatch(html, /cms::|:rating/);
});
