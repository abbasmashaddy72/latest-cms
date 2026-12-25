/** Local-only browser suite. Use a disposable seeded project and an authorised CMS session. */
import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { isLivewireEndpoint } from '../../../../scripts/browser/support.mjs';
import { launchChromium } from '../../../../scripts/browser/launch.mjs';
import { browserConfiguration } from '../../../../scripts/browser/test-config.mjs';
import { fileURLToPath } from 'node:url';
const root = fileURLToPath(new URL('../../../../', import.meta.url));
const timeout = Number(process.env.CMS_BROWSER_TIMEOUT ?? browserConfiguration(root).timeout ?? 30000);
if (!Number.isSafeInteger(timeout) || timeout < 1000 || timeout > 120000)
    throw new Error('CMS browser timeout must be between 1000 and 120000 milliseconds.');
const base = process.env.CMS_BASE_URL || process.env.BROWSER_CENTRAL_URL || process.env.APP_URL;
if (!base) throw new Error('Set CMS_BASE_URL to your disposable local website.');
const browser = await launchChromium(chromium);
const context = await browser.newContext(
    process.env.CMS_STORAGE_STATE ? { storageState: process.env.CMS_STORAGE_STATE } : {},
);
context.setDefaultTimeout(timeout);
context.setDefaultNavigationTimeout(timeout);
const reportDirectory = process.env.CMS_REPORT_DIRECTORY;
if (reportDirectory) {
    fs.mkdirSync(reportDirectory, { recursive: true });
    await context.tracing.start({ screenshots: true, snapshots: true, sources: false });
}
const page = await context.newPage();
const errors = [];
page.on('pageerror', (error) => errors.push(error.message));
try {
    for (const width of [390, 820, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(base);
        await page.locator('#website-app h1').waitFor();
        assert.ok(await page.locator('#website-app h1').innerText());
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false);
        await page.getByRole('button', { name: /theme|mode/i }).click();
    }
    await page.goto(new URL('/contact', base).href);
    const form = page.locator('form').first();
    await form.waitFor();
    const verification = form.locator('[data-form-verification]');
    if (await verification.count()) {
        await page.route(
            '**/website-forms/*/challenge',
            (route) => route.fulfill({ status: 429, contentType: 'application/json', body: '{}' }),
            { times: 1 },
        );
        await verification.getByRole('button').click();
        await verification.getByRole('alert').waitFor();
        assert.equal(await verification.getByRole('button').isEnabled(), true);
        await verification.getByRole('button').click();
        await verification
            .getByRole('status')
            .filter({ hasText: /complete/i })
            .waitFor({ timeout: 60000 });
        assert.equal(await verification.getByRole('button').isDisabled(), true);
    }
    if (process.env.CMS_ALLOW_SUBMISSION === '1') {
        await form.locator('input[type=text]').first().fill('Local browser check');
        await form.locator('input[type=email]').fill('local-check@example.test');
        await form.locator('textarea').fill('This enquiry is created by the local browser test.');
        await form.locator('input[type=checkbox]').check();
        await form.getByRole('button', { name: /submit/i }).click();
        await form.locator('p[role=status]').waitFor({ timeout: 60000 });
    }
    if (process.env.CMS_STORAGE_STATE && process.env.CMS_EDIT_URL) {
        await page.goto(process.env.CMS_EDIT_URL);
        const field = page.locator('input[id="data.title"]');
        await field.waitFor();
        const original = await field.inputValue(),
            changed = `Local draft ${Date.now()}`;
        await field.fill(changed);
        await field.blur();
        await page.locator('[data-preview-trigger]').click();
        const frame = page.frameLocator('[data-website-preview]');
        await frame.getByRole('heading', { level: 1, name: changed }).waitFor();
        const publicPage = await context.newPage();
        await publicPage.goto(base);
        assert.notEqual(await publicPage.locator('h1').innerText(), changed);
        await publicPage.close();
        await page.keyboard.press('Escape');
        await Promise.all([
            page.waitForResponse((response) => isLivewireEndpoint(new URL(response.url()).pathname) && response.ok()),
            page.getByRole('button', { name: 'Save Draft', exact: true }).click(),
        ]);
        await page.reload();
        assert.equal(await field.inputValue(), changed);
        // Explicit publishing intentionally changes the disposable test site.
        if (process.env.CMS_ALLOW_PUBLISH === '1') {
            await page.getByRole('button', { name: 'Publish', exact: true }).click();
            await page
                .getByRole('dialog')
                .getByRole('button', { name: /confirm|publish/i })
                .last()
                .click();
            await page.waitForResponse(
                (response) => isLivewireEndpoint(new URL(response.url()).pathname) && response.ok(),
            );
        }
        await field.fill(original);
        await field.blur();
        await page.getByRole('button', { name: 'Save Draft', exact: true }).click();
    }
    if (process.env.CMS_STORAGE_STATE && process.env.CMS_SETTINGS_URL) {
        await page.goto(process.env.CMS_SETTINGS_URL);
        await page.getByRole('tab', { name: 'Theme', exact: true }).click();
        await page
            .locator('input[type=range]:visible')
            .first()
            .evaluate((input) => {
                input.value = input.min;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        await page.getByRole('tab', { name: 'Website', exact: true }).click();
        await page.locator('[data-preview-trigger]').click();
        await page.frameLocator('[data-website-preview]').locator('#website-app h1').waitFor();
        await page.keyboard.press('Escape');
        await page.getByRole('tab', { name: 'Contact', exact: true }).click();
        await page.locator('.leaflet-container').first().waitFor();
    }
    assert.deepEqual(errors, []);
} catch (error) {
    if (reportDirectory) {
        await page.screenshot({ path: path.join(reportDirectory, 'failure.png'), fullPage: true }).catch(() => {});
        fs.writeFileSync(
            path.join(reportDirectory, 'failure.json'),
            JSON.stringify({ message: error.message, url: page.url(), pageErrors: errors }, null, 2),
        );
    }
    throw error;
} finally {
    if (reportDirectory) await context.tracing.stop({ path: path.join(reportDirectory, 'trace.zip') });
    await context.close();
    await browser.close();
}
