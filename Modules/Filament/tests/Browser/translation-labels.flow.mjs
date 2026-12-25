import assert from 'node:assert/strict';
import { openWorkflowPage, recordPageFlow } from '../../../../scripts/browser/workflow-support.mjs';

async function translationLabels(page, scope, env, output) {
    const operations = [];
    for (const suffix of [
        'motor-policies.index',
        'insurance-companies.index',
        'employees.index',
        'tickets.index',
        'leads.index',
    ]) {
        const route = scope.routes.find((item) => item.name.endsWith(suffix));
        assert.ok(route, `Registered route missing: ${suffix}`);
        await openWorkflowPage(page, scope.origin + route.uri);
        const heading = page.locator('.fi-header-heading').first();
        await heading.waitFor({ state: 'visible', timeout: 30000 });
        const navigation = page.locator(`.fi-sidebar a[href$="${route.uri}"] .fi-sidebar-item-label`).first();
        const normalize = (value) => value.replace(/\s+/g, ' ').trim();
        const expected = normalize(await navigation.innerText());
        assert.equal(normalize(await heading.innerText()), expected, `Heading differs from navigation: ${suffix}`);
        for (const dark of [false, true]) {
            await page.evaluate((enabled) => document.documentElement.classList.toggle('dark', enabled), dark);
            const text = await page.locator('.fi-main').innerText();
            assert.doesNotMatch(
                text,
                /\b[a-z][a-z_-]*::(?:actions|blade|dashboard|enum_labels|labels|messages|navigations|notifications|tabs)\./,
            );
        }
        operations.push({
            operation: 'translated_navigation_and_heading',
            route: route.name,
            heading: expected,
            status: 'passed',
        });
        await recordPageFlow(page, output, scope, route, 'workflow_verified');
    }
    return operations;
}

export const browserFlows = [
    {
        id: 'translation-labels',
        readOnly: true,
        panel: 'insure360',
        module: 'filament',
        route: 'motor-policies.index',
        operations: ['translated_navigation_and_heading'],
        order: 5,
        execute: translationLabels,
    },
];
