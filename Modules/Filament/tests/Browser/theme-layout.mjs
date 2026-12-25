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
        'Usage: node Modules/Filament/tests/Browser/theme-layout.mjs\nRead-only Client View layout probes using all registered built theme stylesheets and the exported native Filament palette shades. Does not save appearance preferences or modify accounts. Requires current central session and palettes.json under the UI-layout report directory. This validates stylesheet/layout integration, not every appearance-specific JavaScript effect.',
    );
    process.exit(0);
}
const root = process.cwd(),
    origin = 'https://insure360.test',
    out = 'storage/test-reports/ui-layout/20261025/theme-matrix';
privateDirectory(out);
const catalogue = JSON.parse(fs.readFileSync('Modules/Filament/resources/css/themes/catalogue.json', 'utf8'));
const manifest = JSON.parse(fs.readFileSync('public/build/manifest.json', 'utf8'));
const palettes = JSON.parse(fs.readFileSync('storage/test-reports/ui-layout/20261025/palettes.json', 'utf8'));
const coverage = JSON.parse(fs.readFileSync('storage/test-reports/ux-help/20261025/coverage.json', 'utf8'));
const client = coverage.contexts.central.routes.find(
    (r) => r.name === 'filament.central.resources.clients.view' && r.status === 'passed',
);
if (!client) throw new Error('No existing authorized client path');
const nativePath = '/build/' + manifest[catalogue['platform-default'].asset].file;
const cssPaths = Object.values(catalogue)
    .map((t) => '/build/' + manifest[t.asset].file)
    .filter((p) => p !== nativePath);
const results = [];
const browser = await launchChromium(chromium, { ...environment(root), BROWSER_HEADLESS: 'true' });
try {
    const context = await browser.newContext({
        storageState: savedAuthenticationState(root, origin, 'central'),
        ignoreHTTPSErrors: true,
    });
    await context.route('**/*', (r) => (permittedHelpRequest(r.request(), origin) ? r.continue() : r.abort()));
    for (const [key, theme] of Object.entries(catalogue)) {
        const page = await context.newPage();
        await page.goto(origin + client.path, { waitUntil: 'domcontentloaded' });
        await page.locator('[data-client-module-catalogue]').waitFor();
        await page.evaluate(
            async ({ oldPaths, source, nativePath }) => {
                const old = [...document.querySelectorAll('link[rel="stylesheet"]')].filter((l) =>
                    oldPaths.includes(new URL(l.href).pathname),
                );
                if (new URL(source).pathname === nativePath) {
                    old.forEach((l) => l.remove());
                    return;
                }
                const link = document.createElement('link');
                link.rel = 'stylesheet';
                link.href = source;
                const ready = new Promise((resolve, reject) => {
                    link.onload = resolve;
                    link.onerror = reject;
                });
                if (old[0]) old[0].before(link);
                else document.head.append(link);
                await ready;
                old.forEach((l) => l.remove());
            },
            { oldPaths: cssPaths, source: origin + '/build/' + manifest[theme.asset].file, nativePath },
        );
        for (const width of [390, 768, 1440]) {
            await page.setViewportSize({ width, height: 1000 });
            for (const mode of ['light', 'dark']) {
                await page.evaluate((v) => document.documentElement.classList.toggle('dark', v), mode === 'dark');
                await page.waitForTimeout(150);
                const measured = await page.evaluate(() => ({
                    width: innerWidth,
                    overflow: document.documentElement.scrollWidth > innerWidth + 2,
                    overflow_elements: [...document.querySelectorAll('.fi-main *')]
                        .filter(
                            (e) =>
                                e.getBoundingClientRect().width > 0 && e.getBoundingClientRect().right > innerWidth + 3,
                        )
                        .slice(0, 8)
                        .map((e) => ({
                            tag: e.tagName,
                            classes: String(e.className).slice(0, 120),
                            width: e.getBoundingClientRect().width,
                            right: e.getBoundingClientRect().right,
                        })),
                    cards: [...document.querySelectorAll('[data-client-module-catalogue] [wire\\:key]')].map((c) => ({
                        width: c.getBoundingClientRect().width,
                        clipped: [...c.querySelectorAll('.fi-badge-label,.fi-badge-label-ctn')].some(
                            (e) => e.scrollWidth > e.clientWidth + 2,
                        ),
                    })),
                }));
                results.push({
                    theme: key,
                    width,
                    mode,
                    kind: 'stylesheet-layout',
                    status:
                        !measured.overflow && measured.cards.every((c) => !c.clipped && c.width >= 250)
                            ? 'passed'
                            : 'failed',
                    measured,
                });
            }
        }
        for (const [name, palette] of Object.entries(palettes)) {
            await page.evaluate(
                (shades) =>
                    Object.entries(shades).forEach(([shade, color]) =>
                        document.documentElement.style.setProperty('--primary-' + shade, color),
                    ),
                palette.shades,
            );
            const active = await page.evaluate(() =>
                getComputedStyle(document.documentElement).getPropertyValue('--primary-500').trim(),
            );
            results.push({
                theme: key,
                palette: name,
                kind: 'dynamic-palette',
                status: active === palette.shades['500'] ? 'passed' : 'failed',
            });
        }
        await page.screenshot({ path: `${out}/${key}-1440-dark.png`, fullPage: true });
        await page.close();
        writeJson(`${out}/results.json`, {
            scope: 'built stylesheet and palette layout probes; preferences unchanged',
            results,
        });
        console.log(key, results.filter((r) => r.theme === key && r.status === 'failed').length ? 'FAILED' : 'PASSED');
    }
    await context.close();
} finally {
    await browser.close();
}
process.exitCode = results.some((r) => r.status === 'failed') ? 1 : 0;
