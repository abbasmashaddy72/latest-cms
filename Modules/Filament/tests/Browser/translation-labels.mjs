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
        'Usage: node Modules/Filament/tests/Browser/translation-labels.mjs [--rerun=REPORT/results.json]\nRead-only translation audit of affected Broker, Central and CMS pages using saved authorized sessions and existing coverage paths. Inspects visible text, field labels, action names and tabs for raw translation keys in light/dark modes. Never saves forms or invokes business actions.',
    );
    process.exit(0);
}
const root = process.cwd();
const out = 'storage/test-reports/translations/20261026/browser';
privateDirectory(out);
const coverage = JSON.parse(fs.readFileSync('storage/test-reports/ux-help/20261025/coverage.json', 'utf8'));
const contexts = [
    [
        'broker',
        /(?:templates\.(?:index|create)|campaigns\.(?:index|create)|pages\.(?:comms-settings|comms-operations)|motor-policies\.create|pages\.theme)$/,
    ],
    [
        'central',
        /(?:clients\.view|issues\.(?:index|view)|tickets\.view|templates\.create|pages\.(?:platform-settings|module-management|operations))$/,
    ],
    ['cms-tenant', /(?:pages\.website-settings|pages\.(?:index|create)|posts\.create|form-definitions\.create)$/],
];
const rerunArg = process.argv.find((arg) => arg.startsWith('--rerun='));
const previous = rerunArg ? JSON.parse(fs.readFileSync(rerunArg.slice(8), 'utf8')).results : [];
const results = previous.filter((row) => row.status === 'passed');
const browser = await launchChromium(chromium, { ...environment(root), BROWSER_HEADLESS: 'true' });
try {
    for (const [name, pattern] of contexts) {
        const target = coverage.contexts[name];
        const origin = name === 'central' ? 'https://insure360.test' : 'https://demo-insurance-broker.insure360.test';
        const context = await browser.newContext({
            storageState: savedAuthenticationState(root, origin, target.scope),
            ignoreHTTPSErrors: true,
            viewport: { width: 1440, height: 1000 },
        });
        await context.route('**/*', (route) =>
            permittedHelpRequest(route.request(), origin) ? route.continue() : route.abort(),
        );
        const page = await context.newPage();
        for (const entry of target.routes.filter(
            (r) =>
                r.status === 'passed' &&
                r.path &&
                pattern.test(r.name) &&
                (!rerunArg || previous.some((row) => row.route === r.name && row.status !== 'passed')),
        )) {
            const row = { context: name, route: entry.name, status: 'running', checks: [], milliseconds: 0 };
            const started = Date.now();
            try {
                const response = await page.goto(origin + entry.path, {
                    waitUntil: 'domcontentloaded',
                    timeout: 45000,
                });
                if (!response?.ok()) throw new Error('HTTP ' + response?.status());
                if (new URL(page.url()).pathname !== entry.path) throw new Error('Authorized page was not reached');
                await page.locator('.fi-page').first().waitFor({ timeout: 20000 });
                await page
                    .locator('.fi-loading-indicator:visible')
                    .waitFor({ state: 'hidden', timeout: 2000 })
                    .catch(() => {});
                const cookie = page.locator('.js-cookie-consent-agree');
                if (await cookie.isVisible()) await cookie.click();
                const inspect = async (label) => {
                    const state = await page.evaluate(() => {
                        const visible = (e) => e.checkVisibility({ checkOpacity: true, checkVisibilityCSS: true });
                        const root = document.querySelector('.fi-main');
                        const labels = [...root.querySelectorAll('label,button,[role=tab],h1,h2,h3,[aria-label]')]
                            .filter(visible)
                            .map((e) => e.getAttribute('aria-label') || e.textContent.trim());
                        const text = root.innerText + '\n' + labels.join('\n');
                        return {
                            raw_keys: [...new Set(text.match(/\b[a-z][a-z0-9_-]*::[a-z_]+\.[a-zA-Z0-9_.-]+/g) ?? [])],
                            heading: root.querySelector('h1')?.innerText.trim(),
                            label_count: labels.filter(Boolean).length,
                        };
                    });
                    if (state.raw_keys.length) throw new Error('Raw translation keys: ' + state.raw_keys.join(', '));
                    if (!state.heading || state.label_count < 3) throw new Error('Page labels did not render');
                    row.checks.push({ state: label, ...state });
                };
                for (const mode of ['light', 'dark']) {
                    await page.evaluate(
                        (dark) => document.documentElement.classList.toggle('dark', dark),
                        mode === 'dark',
                    );
                    await inspect(mode);
                }
                const tabs = page.getByRole('tab');
                const count = await tabs.count();
                for (let i = 0; i < count; i++) {
                    const tab = tabs.nth(i);
                    if (!(await tab.isVisible()) || (await tab.isDisabled())) continue;
                    const label = (await tab.innerText()).trim();
                    await tab.click();
                    await inspect('tab: ' + label);
                }
                if (/website-settings|templates\.create/.test(entry.name)) {
                    await page.screenshot({ path: `${out}/${name}-${entry.name.split('.').slice(-2).join('-')}.png` });
                }
                row.status = 'passed';
            } catch (error) {
                row.status = /Authorized page|HTTP (401|403)/.test(error.message) ? 'blocked' : 'failed';
                row.error = error.message;
            }
            row.milliseconds = Date.now() - started;
            results.push(row);
            writeJson(`${out}/results.json`, { results });
            console.log(`${row.status}: ${row.route} (${row.checks.length} rendered states)`);
        }
        await context.close();
    }
} finally {
    await browser.close();
}
writeJson(`${out}/results.json`, { results });
if (results.some((row) => row.status !== 'passed')) process.exitCode = 1;
