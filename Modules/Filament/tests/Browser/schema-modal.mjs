import assert from 'node:assert/strict';
import fs from 'node:fs';
import { chromium } from 'playwright';
import {
    environment,
    savedAuthenticationState,
    privateDirectory,
    writeJson,
} from '../../../../scripts/browser/support.mjs';
import { launchChromium } from '../../../../scripts/browser/launch.mjs';
import { permittedHelpRequest } from '../../../../scripts/browser/panel-runner.mjs';

if (process.argv.includes('--help')) {
    console.log(
        'Usage: node Modules/Filament/tests/Browser/schema-modal.mjs\nOpens only the source-reviewed City Create modal, measures its native fields at mobile/tablet/desktop widths in light/dark mode, then closes it. Never submits. Requires existing Central Admin session. Other action mounts and business calls stay blocked.',
    );
    process.exit(0);
}
const root = process.cwd(),
    origin = 'https://insure360.test';
const output = 'storage/test-reports/ui-layout/20261025/modal';
privateDirectory(output);
const browser = await launchChromium(chromium, { ...environment(root), BROWSER_HEADLESS: 'true' });
const results = [];
try {
    const context = await browser.newContext({
        storageState: savedAuthenticationState(root, origin, 'central'),
        ignoreHTTPSErrors: true,
    });
    await context.route('**/*', (route) => {
        const request = route.request();
        if (permittedHelpRequest(request, origin)) return route.continue();
        try {
            const url = new URL(request.url());
            const body = request.postDataJSON();
            const permitted =
                url.origin === origin &&
                request.method() === 'POST' &&
                /^\/livewire(?:-[a-z0-9]+)?\/update$/.test(url.pathname) &&
                Array.isArray(body.components) &&
                body.components.length > 0 &&
                body.components.every(
                    (component) =>
                        JSON.parse(component.snapshot).memo.name ===
                            'Modules\\Filament\\Central\\Resources\\CityResource\\Pages\\ManageCities' &&
                        Object.keys(component.updates ?? {}).length === 0 &&
                        Array.isArray(component.calls) &&
                        component.calls.every(
                            (call) =>
                                (call.method === 'mountAction' && call.params?.[0] === 'create') ||
                                call.method === 'unmountAction',
                        ),
                );
            if (permitted) return route.continue();
        } catch {}
        return route.abort();
    });
    const page = await context.newPage();
    await page.goto(origin + '/cadmin/cities', { waitUntil: 'domcontentloaded' });
    await page.locator('.fi-page').waitFor();
    await page.getByRole('button', { name: /^New City$/i }).click();
    const dialog = page.getByRole('dialog').filter({ has: page.locator('.fi-modal-window:visible') });
    await dialog.locator('.fi-modal-window').waitFor();
    await dialog.getByLabel('Name', { exact: false }).first().waitFor();
    for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const mode of ['light', 'dark']) {
            await page.evaluate((dark) => document.documentElement.classList.toggle('dark', dark), mode === 'dark');
            const box = await dialog.locator('.fi-modal-window').boundingBox();
            assert.ok(box && box.width <= width + 1);
            assert.ok(box.x >= -1);
            const fields = await dialog.locator('.fi-fo-field').count();
            assert.ok(fields >= 3);
            await dialog
                .locator('.fi-modal-window')
                .screenshot({ path: `${output}/${width}-${mode}.png`, timeout: 20000 });
            results.push({ width, mode, status: 'passed', fields });
        }
    }
    await page.keyboard.press('Escape');
    await dialog.locator('.fi-modal-window').waitFor({ state: 'hidden' });
    await context.close();
} finally {
    await browser.close();
    writeJson(`${output}/results.json`, {
        results,
        scope: 'source-reviewed Create modal opened and closed; no business submission',
    });
}
console.log(JSON.stringify({ cases: results.length, status: 'passed' }));
