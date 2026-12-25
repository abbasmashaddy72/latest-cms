import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { chromium } from 'playwright';
import { environment, localUrl } from '../../../../scripts/browser/support.mjs';

const root = process.cwd();
const env = environment(root);
assert.ok(['local', 'testing'].includes(env.APP_ENV), 'Run against the local/testing application.');
const base = localUrl(process.env.CMS_BASE_URL || env.APP_URL);
const output = path.join(
    root,
    'storage/test-reports/cookie-consent',
    new Date().toISOString().replaceAll(/[:.]/g, '-'),
);
fs.mkdirSync(output, { recursive: true, mode: 0o700 });
const browser = await chromium.launch({ headless: true });
const report = { checks: [], errors: [] };
try {
    for (const width of [390, 1440]) {
        for (const [surface, pathname] of [
            ['vue', '/'],
            ['filament', '/cadmin/login'],
        ]) {
            const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width, height: 1000 } });
            try {
                const page = await context.newPage();
                page.on('pageerror', (error) => report.errors.push({ surface, width, message: error.message }));
                const response = await page.goto(new URL(pathname, base).href);
                assert.equal(response.status(), 200);
                if (surface === 'vue') await page.locator('#website-app .website').waitFor();
                const banner = page.locator('.js-cookie-consent');
                const accept = banner.locator('.js-cookie-consent-agree');
                await accept.waitFor();
                assert.equal(await banner.count(), 1);
                assert.equal(await accept.isEnabled(), true);
                assert.equal((await accept.getAttribute('class')).includes('fi-btn'), surface === 'filament');
                const layout = await banner.evaluate((element) => {
                    const box = element.getBoundingClientRect();
                    return {
                        left: box.left,
                        right: box.right,
                        width: innerWidth,
                        controls: [...element.querySelectorAll('button,a')].map((control) => {
                            const rect = control.getBoundingClientRect();
                            return {
                                left: rect.left,
                                right: rect.right,
                                height: rect.height,
                                background: getComputedStyle(control).backgroundColor,
                            };
                        }),
                    };
                });
                assert.ok(layout.left >= -1 && layout.right <= width + 1, JSON.stringify(layout));
                for (const control of layout.controls) {
                    assert.ok(
                        control.left >= 0 && control.right <= width && control.height >= 28,
                        JSON.stringify(control),
                    );
                    assert.notEqual(control.background, 'rgba(0, 0, 0, 0)');
                }
                const privacy = banner.locator('a');
                const popupPromise = context.waitForEvent('page');
                await privacy.click();
                const popup = await popupPromise;
                await popup.waitForLoadState('domcontentloaded');
                assert.equal(new URL(popup.url()).pathname, '/privacy-policy');
                await popup.close();
                assert.equal(await banner.isVisible(), true, 'Privacy link must not grant consent.');
                await page.screenshot({ path: path.join(output, `${surface}-${width}.png`) });
                const lightBackground = await banner.evaluate((element) => getComputedStyle(element).backgroundColor);
                if (surface === 'vue') await page.getByRole('button', { name: /theme/i }).click();
                else await page.getByRole('button', { name: 'Enable dark theme' }).click();
                await page.waitForFunction(() => document.documentElement.classList.contains('dark'));
                const darkBackground = await banner.evaluate((element) => getComputedStyle(element).backgroundColor);
                assert.notEqual(darkBackground, lightBackground, 'Banner must render its dark appearance.');
                await privacy.hover();
                const contrast = await privacy.evaluate((element) => {
                    const style = getComputedStyle(element);
                    const canvas = document.createElement('canvas');
                    canvas.width = canvas.height = 1;
                    const context = canvas.getContext('2d', { willReadFrequently: true });
                    const luminance = () => {
                        const channels = [...context.getImageData(0, 0, 1, 1).data].slice(0, 3).map((channel) => {
                            const value = channel / 255;
                            return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
                        });
                        return channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722;
                    };
                    context.fillStyle = getComputedStyle(element.closest('.js-cookie-consent')).backgroundColor;
                    context.fillRect(0, 0, 1, 1);
                    context.fillStyle = style.backgroundColor;
                    context.fillRect(0, 0, 1, 1);
                    const background = luminance();
                    context.fillStyle = style.color;
                    context.fillRect(0, 0, 1, 1);
                    const foreground = luminance();
                    return (Math.max(foreground, background) + 0.05) / (Math.min(foreground, background) + 0.05);
                });
                assert.ok(contrast >= 4.5, `Dark privacy hover contrast: ${contrast}`);
                await page.screenshot({ path: path.join(output, `${surface}-${width}-dark.png`) });
                await accept.click();
                assert.equal(await banner.isVisible(), false);
                const cookie = (await context.cookies()).find((cookie) => cookie.name === 'laravel_cookie_consent');
                assert.equal(cookie?.value, '1');
                await page.reload();
                assert.equal(await page.locator('.js-cookie-consent').count(), 0);
                const next = surface === 'vue' ? '/cadmin/login' : '/';
                await page.goto(new URL(next, base).href);
                assert.equal(
                    await page.locator('.js-cookie-consent').count(),
                    0,
                    'Consent must carry between website and panel.',
                );
                report.checks.push({
                    surface,
                    width,
                    layout: 'passed',
                    dark_mode: 'passed',
                    privacy: 'passed',
                    acceptance: 'passed',
                    reload: 'passed',
                    shared_preference: 'passed',
                    cookie: { secure: cookie.secure, sameSite: cookie.sameSite, path: cookie.path },
                });
            } finally {
                await context.close();
            }
        }
    }
    assert.deepEqual(report.errors, []);
    report.status = 'passed';
} catch (error) {
    report.status = 'failed';
    report.error = error.stack;
    process.exitCode = 1;
} finally {
    await browser.close();
    fs.writeFileSync(path.join(output, 'summary.json'), `${JSON.stringify(report, null, 2)}\n`, { mode: 0o600 });
    console.log(`${report.status}: ${output}`);
    if (report.error) console.error(report.error);
}
