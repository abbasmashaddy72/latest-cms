import fs from 'node:fs';
import path from 'node:path';
import { createHash } from 'node:crypto';
import { parseArgs } from 'node:util';
import { chromium } from 'playwright';
import {
    environment,
    savedAuthenticationState,
    privateDirectory,
    writeJson,
} from '../../../../scripts/browser/support.mjs';
import { launchChromium } from '../../../../scripts/browser/launch.mjs';
import { permittedHelpRequest } from '../../../../scripts/browser/panel-runner.mjs';
import { auditResponsiveUi } from '../../../../scripts/browser/uiux.mjs';

const { values } = parseArgs({
    options: {
        help: { type: 'boolean' },
        context: { type: 'string', default: 'central' },
        match: { type: 'string' },
        phase: { type: 'string', default: 'after' },
        workers: { type: 'string', default: '2' },
        rerun: { type: 'string' },
    },
});
if (values.help) {
    console.log(
        'Usage: node Modules/Filament/tests/Browser/schema-layout.mjs --context=central|broker|cms-tenant|cms-central|customer|sub-agent [--match=ROUTE_REGEX] [--phase=after] [--workers=2] [--rerun=REPORT/results.json]\nRead-only rendered layout audit using existing route/session evidence. Measures mobile/tablet/desktop in light/dark mode, records screenshots and actual schema geometry. Never saves forms or invokes business actions. Missing sessions/records remain blocked.',
    );
    process.exit(0);
}
if (!/^[a-z0-9-]+$/.test(values.phase)) throw new Error('Invalid phase');
const root = process.cwd();
const coverage = JSON.parse(fs.readFileSync('storage/test-reports/ux-help/20261025/coverage.json', 'utf8'));
const target = coverage.contexts[values.context];
if (!target) throw new Error('Unknown context');
const origin = ['central', 'cms-central'].includes(values.context)
    ? 'https://insure360.test'
    : 'https://demo-insurance-broker.insure360.test';
const output = path.join(
    root,
    'storage/test-reports/ui-layout/20261025',
    `${values.phase}-${values.context}-${Date.now()}`,
);
privateDirectory(output);
let queue = target.routes.filter(
    (r) => r.status === 'passed' && r.path && (!values.match || new RegExp(values.match).test(r.name)),
);
if (values.rerun) {
    const prior = path.resolve(values.rerun);
    if (!prior.startsWith(path.join(root, 'storage/test-reports/ui-layout/'))) throw new Error('Invalid report');
    const names = new Set(
        JSON.parse(fs.readFileSync(prior, 'utf8'))
            .results.filter((r) => r.status === 'failed' || r.status === 'review')
            .map((r) => r.route),
    );
    queue = queue.filter((r) => names.has(r.name));
}
const workers = Number(values.workers);
if (![1, 2].includes(workers)) throw new Error('Use one or two workers');
const results = [];
const env = environment(root);
const browser = await launchChromium(chromium, { ...env, BROWSER_HEADLESS: 'true' });
try {
    await Promise.all(
        Array.from({ length: workers }, async () => {
            const context = await browser.newContext({
                storageState: savedAuthenticationState(root, origin, target.scope),
                ignoreHTTPSErrors: true,
                viewport: { width: 1440, height: 1000 },
            });
            await context.route('**/*', (route) =>
                permittedHelpRequest(route.request(), origin) ? route.continue() : route.abort(),
            );
            const page = await context.newPage();
            page.setDefaultTimeout(15000);
            while (queue.length) {
                const entry = queue.shift();
                const started = Date.now();
                const row = {
                    route: entry.name,
                    path: entry.path,
                    class: entry.class,
                    status: 'running',
                    cases: [],
                    browser_errors: [],
                };
                const error = (e) => row.browser_errors.push(e.message);
                page.on('pageerror', error);
                try {
                    const response = await page.goto(origin + entry.path, {
                        waitUntil: 'domcontentloaded',
                        timeout: 45000,
                    });
                    if (!response?.ok()) throw new Error('HTTP ' + response?.status());
                    await page.locator('.fi-page').first().waitFor({ timeout: 30000 });
                    if (new URL(page.url()).pathname.replace(/\/$/, '') !== entry.path.replace(/\/$/, ''))
                        throw new Error('Did not reach authorized page');
                    await page.addStyleTag({
                        content:
                            '*,*::before,*::after{transition-duration:0s!important;animation-duration:0s!important}',
                    });
                    for (const mode of ['light', 'dark']) {
                        await page.evaluate(
                            (dark) => document.documentElement.classList.toggle('dark', dark),
                            mode === 'dark',
                        );
                        const observations = await auditResponsiveUi(page, {
                            directory: output,
                            route: entry.name + '-' + mode,
                            module: entry.topic_class.split('\\')[1] ?? 'shared',
                            panel: target.panel,
                            sanitize: (x) => x,
                            requestedWidths: [390, 768, 1440],
                            captureEvidence: false,
                            interactive: true,
                            evidenceTimeout: 20000,
                        });
                        for (const observed of observations) row.cases.push({ mode, ...observed });
                    }
                    const geometry = await page.evaluate(() => {
                        const visible = (e) =>
                            e.getBoundingClientRect().width > 0 && e.getBoundingClientRect().height > 0;
                        const badges = [
                            ...document.querySelectorAll('.fi-main .fi-badge-label-ctn,.fi-main .fi-badge-label'),
                        ]
                            .filter(visible)
                            .filter((e) => e.scrollWidth > e.clientWidth + 2)
                            .map((e) => e.textContent.trim());
                        const catalogue = document.querySelector('[data-client-module-catalogue]');
                        const section = catalogue?.closest('.fi-section');
                        const schema = section?.closest('.fi-sc');
                        return {
                            truncated_badges: badges,
                            sections: [...document.querySelectorAll('.fi-main .fi-section')]
                                .filter(visible)
                                .map((e) => ({
                                    heading: e.querySelector('.fi-section-header-heading')?.textContent.trim(),
                                    width: Math.round(e.getBoundingClientRect().width),
                                })),
                            module_width: section?.getBoundingClientRect().width,
                            content_width: schema?.getBoundingClientRect().width,
                            fields: document.querySelectorAll('.fi-fo-field').length,
                            entries: document.querySelectorAll('.fi-in-entry').length,
                        };
                    });
                    row.geometry = geometry;
                    const moduleRegression =
                        geometry.module_width &&
                        geometry.content_width &&
                        geometry.module_width < geometry.content_width * 0.9;
                    row.status =
                        moduleRegression ||
                        row.browser_errors.length ||
                        geometry.truncated_badges.length ||
                        row.cases.some((c) =>
                            c.findings.some((f) =>
                                [
                                    'document_horizontal_overflow',
                                    'overlapping_header_or_form_actions',
                                    'visible_controls_without_accessible_name',
                                ].includes(f),
                            ),
                        )
                            ? 'review'
                            : 'passed';
                    const key = createHash('sha256').update(entry.name).digest('hex').slice(0, 12);
                    if (
                        row.status === 'review' ||
                        /clients\.(view|create|edit)$|module-management|motor-policies\.(create|edit|view)$|pages\.theme$/.test(
                            entry.name,
                        )
                    ) {
                        row.screenshot = path.join(output, key + '-1440-dark.png');
                        await page.screenshot({
                            path: row.screenshot,
                            fullPage: /clients\.view$/.test(entry.name),
                            timeout: 20000,
                        });
                    }
                } catch (e) {
                    row.status = 'failed';
                    row.error = e.message;
                    row.error_headings = await page
                        .locator('h1,h2')
                        .allTextContents()
                        .catch(() => []);
                    const failedPath = path.join(
                        output,
                        createHash('sha256').update(entry.name).digest('hex').slice(0, 12) + '-failure.png',
                    );
                    await page
                        .screenshot({ path: failedPath, timeout: 20000 })
                        .then(() => {
                            row.screenshot = failedPath;
                        })
                        .catch(() => {});
                } finally {
                    page.off('pageerror', error);
                    row.duration_ms = Date.now() - started;
                    results.push(row);
                    writeJson(path.join(output, 'results.json'), { context: values.context, results });
                    console.log(row.status.toUpperCase(), entry.name, row.error ?? '');
                }
            }
            await context.close();
        }),
    );
} finally {
    await browser.close();
}
console.log(
    JSON.stringify({
        counts: results.reduce((a, r) => ((a[r.status] = (a[r.status] ?? 0) + 1), a), {}),
        report: path.relative(root, output),
    }),
);
process.exitCode = results.some((r) => r.status !== 'passed') ? 1 : 0;
