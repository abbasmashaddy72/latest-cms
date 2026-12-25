import test from 'node:test';
import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import { launchChromium } from '../../../../scripts/browser/launch.mjs';
import { auditResponsiveUi } from '../../../../scripts/browser/uiux.mjs';
import { privateDirectory } from '../../../../scripts/browser/support.mjs';

test('layout audit excludes collapsed details but still flags an exposed unnamed control', async () => {
    const output = 'storage/test-reports/ui-layout/20261025/visibility-contract';
    privateDirectory(output);
    const browser = await launchChromium(chromium, { ...process.env, BROWSER_HEADLESS: 'true' });
    try {
        const page = await browser.newPage();
        await page.setContent(
            '<main><button>Visible action</button><details><summary>More</summary><button id="unnamed"></button></details></main>',
        );
        const options = {
            directory: output,
            route: 'visibility',
            module: 'Filament',
            panel: 'contract',
            sanitize: (x) => x,
            requestedWidths: [390],
            interactive: false,
        };
        const collapsed = await auditResponsiveUi(page, options);
        assert.deepEqual(collapsed[0].snapshot.unnamed_controls, []);
        await page.locator('details').evaluate((element) => {
            element.open = true;
        });
        const expanded = await auditResponsiveUi(page, options);
        assert.equal(expanded[0].snapshot.unnamed_controls.length, 1);
        assert.equal(expanded[0].snapshot.unnamed_controls[0].id, 'unnamed');
        await page.setContent('<main><button><span role="img" aria-label="Icon preview">★</span></button></main>');
        assert.equal(await page.getByRole('button', { name: 'Icon preview' }).count(), 1);
        const labelledIcon = await auditResponsiveUi(page, options);
        assert.deepEqual(labelledIcon[0].snapshot.unnamed_controls, []);
    } finally {
        await browser.close();
    }
});

test('responsive audit waits for finite exit transitions and still reports persistent clipping', async () => {
    const output = 'storage/test-reports/Resource-UI-2026-10-29/transition-contract';
    privateDirectory(output);
    const browser = await launchChromium(chromium, { ...process.env, BROWSER_HEADLESS: 'true' });
    try {
        const page = await browser.newPage();
        const options = {
            directory: output,
            route: 'transition',
            module: 'Filament',
            panel: 'contract',
            sanitize: (x) => x,
            requestedWidths: [390],
            interactive: false,
        };
        await page.setContent(
            '<style>@keyframes leave { from { opacity: 1 } to { opacity: 0 } }</style><button id="leaving" style="position:absolute;left:-8px;animation:leave 350ms forwards">Support</button>',
        );
        const settled = await auditResponsiveUi(page, options);
        assert.deepEqual(settled[0].snapshot.clipped_controls, []);
        await page.setContent('<button id="clipped" style="position:absolute;left:-8px">Support</button>');
        const persistent = await auditResponsiveUi(page, options);
        assert.ok(persistent[0].snapshot.clipped_controls.some((control) => control.id === 'clipped'));
    } finally {
        await browser.close();
    }
});
