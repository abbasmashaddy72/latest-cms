import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseArgs } from 'node:util';
import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import {
    environment,
    localUrl,
    privateDirectory,
    writeJson,
    savedAuthenticationState,
} from '../../../../scripts/browser/support.mjs';
import { launchChromium } from '../../../../scripts/browser/launch.mjs';
import { permittedRequest } from '../../../../scripts/browser/panel-runner.mjs';

const root = fileURLToPath(new URL('../../../../', import.meta.url));
const { values } = parseArgs({
    options: {
        help: { type: 'boolean' },
        origin: { type: 'string' },
        panel: { type: 'string', default: 'tenant' },
        path: { type: 'string' },
        title: { type: 'string' },
        section: { type: 'string', default: 'Listing' },
    },
});
if (values.help) {
    console.log(
        'Usage: node Modules/Filament/tests/Browser/contextual-help.mjs --origin=https://LOCAL.test --panel=tenant|central [--path=/panel/page --title="Guide title" --section="Section heading"]\nChecks only contextual Help, keyboard, responsive light/dark presentation with an existing authorized saved browser session; never submits business forms. Run Broker tenant first, Central Admin second.',
    );
    process.exit(0);
}
const origin = localUrl(values.origin);
assert.ok(['tenant', 'central'].includes(values.panel));
const target = values.path
    ? { path: values.path, title: values.title }
    : values.panel === 'tenant'
      ? { path: '/insure360/fuel-types', title: 'Fuel types' }
      : { path: '/cadmin/modules', title: 'Modules' };
assert.ok(
    target.path.startsWith('/') && !target.path.startsWith('//') && target.title,
    'An explicit path requires a title.',
);
const state = savedAuthenticationState(root, origin, values.panel);
const reportRoot = path.join(root, 'storage/test-reports/ux-help', new Date().toISOString().slice(0, 10), values.panel);
privateDirectory(reportRoot);
const env = environment(root);
const assetOrigin = localUrl(env.ASSET_URL || env.APP_URL);
const browser = await launchChromium(chromium, { ...env, BROWSER_HEADLESS: 'true' });
const context = await browser.newContext({ storageState: state, ignoreHTTPSErrors: true });
const page = await context.newPage();
const errors = [];
page.on('pageerror', (error) => errors.push(error.stack || error.message));
page.on('console', (message) => {
    if (message.type() === 'warning' || message.type() === 'error') errors.push(message.text());
});
const results = [];
try {
    // Help inspection does not submit business forms or invoke Livewire write actions.
    await page.route('**/*', (route) => {
        const request = route.request();
        if (!permittedRequest(request, origin)) return route.abort();
        if (!request.url().startsWith('data:') && ![origin, assetOrigin].includes(new URL(request.url()).origin))
            return route.abort();
        return route.continue();
    });
    const response = await page.goto(origin + target.path, { waitUntil: 'networkidle' });
    assert.ok(response?.ok(), 'The selected help page must load successfully.');
    assert.equal(new URL(page.url()).pathname, target.path, 'Saved authentication must reach the intended page.');
    const help = page.locator('[data-ux-help]').first();
    await help.waitFor({ state: 'visible' });
    for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        for (const mode of ['light', 'dark']) {
            await page.evaluate((dark) => document.documentElement.classList.toggle('dark', dark), mode === 'dark');
            const trigger = help.getByRole('button', { name: 'How to use this page: ' + target.title, exact: true });
            await trigger.click();
            const dialog = page.getByRole('dialog', { name: target.title, exact: true });
            await dialog.locator('.fi-modal-window').waitFor({ state: 'visible' });
            const nav = dialog.getByRole('navigation', { name: 'Help sections' });
            await nav.getByRole('button', { name: values.section, exact: true }).click();
            assert.equal(
                await nav.getByRole('button', { name: values.section, exact: true }).getAttribute('aria-current'),
                'location',
            );
            assert.equal(await dialog.locator('a[href^="/docs"], a[href^="javascript:"], pre code').count(), 0);
            const bounds = await dialog.locator('.fi-modal-window').boundingBox();
            assert.ok(bounds && bounds.width <= width + 1, 'Help window must fit the viewport.');
            await page.keyboard.press('Tab');
            assert.ok(
                await dialog.evaluate((element) => element.contains(document.activeElement)),
                'Keyboard focus must remain in the modal.',
            );
            await dialog
                .locator('.fi-modal-window')
                .screenshot({ path: path.join(reportRoot, `${width}-${mode}.png`) });
            await page.keyboard.press('Escape');
            await dialog.locator('.fi-modal-window').waitFor({ state: 'hidden' });
            results.push({
                width,
                mode,
                status: 'passed',
                checks: ['open', 'section navigation', 'focus', 'escape', 'viewport', 'developer isolation'],
            });
        }
    }
    assert.deepEqual(errors, [], 'Help must not introduce browser JavaScript errors.');
    writeJson(path.join(reportRoot, 'results.json'), { panel: values.panel, path: target.path, results, errors });
    console.log(
        JSON.stringify({
            panel: values.panel,
            cases: results.length,
            status: 'passed',
            report: path.relative(root, reportRoot),
        }),
    );
} catch (error) {
    writeJson(path.join(reportRoot, 'failure.json'), { panel: values.panel, error: error.message, errors });
    throw error;
} finally {
    await context.close();
    await browser.close();
}
