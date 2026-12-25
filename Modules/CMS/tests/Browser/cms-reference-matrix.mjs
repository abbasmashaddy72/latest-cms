import { chromium } from 'playwright';
import { launchChromium } from '../../../../scripts/browser/launch.mjs';
import assert from 'node:assert/strict';
if (!process.env.CMS_BASE_URL || !process.env.CMS_STORAGE_STATE)
    throw new Error('Set CMS_BASE_URL and CMS_STORAGE_STATE. Enable CMS reference fixtures only locally.');
const browser = await launchChromium(chromium);
const context = await browser.newContext({ storageState: process.env.CMS_STORAGE_STATE });
const page = await context.newPage();
try {
    for (const header of ['clean', 'colored'])
        for (const footer of ['regular', 'dual_tone'])
            for (const surface of ['solid', 'glass'])
                for (const mode of ['light', 'dark']) {
                    await page.goto(
                        new URL(`/cms-reference/${header}/${footer}/${surface}/${mode}`, process.env.CMS_BASE_URL).href,
                    );
                    await page.locator(`#website-app [data-header="${header}"]`).waitFor();
                    assert.equal(await page.locator(`[data-footer="${footer}"]`).count(), 1);
                    assert.equal(await page.locator(`[data-surface="${surface}"]`).count(), 1);
                }
} finally {
    await context.close();
    await browser.close();
}
