import assert from 'node:assert/strict';
import { active, openWorkflowPage, recordPageFlow } from '../../../../scripts/browser/workflow-support.mjs';

const componentName = 'Modules\\Developer\\Filament\\Central\\Pages\\ScheduleMonitor';

export const browserFlows = [
    {
        id: 'developer-schedule-monitor-tabs',
        readOnly: true,
        panel: 'central',
        module: 'developer',
        route: 'schedule-monitor',
        operations: ['native_table_tabs'],
        async execute(page, scope, env, output) {
            const route = scope.routes.find((item) => item.name.endsWith('schedule-monitor'));
            assert.ok(route, 'Schedule Monitor is registered');
            const errors = [];
            const onError = (error) => errors.push(error.message);
            page.on('pageerror', onError);
            try {
                await openWorkflowPage(page, scope.origin + route.uri);
                const id = await page.locator('.fi-page[wire\\:id]').getAttribute('wire:id');
                active.set(page, {
                    basePath: new URL(page.url()).pathname,
                    readOnlyUpdates: new Map([[componentName, new Set(['activeTab'])]]),
                });
                for (const [tab, label] of [
                    ['history', 'Execution history'],
                    ['commands', 'Artisan commands'],
                    ['schedules', 'Available schedules'],
                ]) {
                    const responsePromise = page.waitForResponse((response) => {
                        if (!response.url().includes('/livewire') || response.request().method() !== 'POST')
                            return false;
                        return (response.request().postDataJSON()?.components ?? []).some(
                            (component) =>
                                JSON.parse(component.snapshot).memo.name === componentName &&
                                Object.hasOwn(component.updates ?? {}, 'activeTab'),
                        );
                    });
                    await page.locator('.fi-tabs').getByRole('button', { name: label, exact: true }).click();
                    const response = await responsePromise;
                    assert.equal(response.status(), 200);
                    const payload = await response.json();
                    assert.ok(
                        payload.components.some((component) => JSON.parse(component.snapshot).data.activeTab === tab),
                    );
                    await page.waitForFunction(({ id, tab }) => window.Livewire.find(id).$get('activeTab') === tab, {
                        id,
                        tab,
                    });
                    await page.waitForLoadState('networkidle');
                    assert.equal(await page.locator('.fi-ta').count(), 1);
                }
                assert.deepEqual(errors, []);
                await recordPageFlow(page, output, scope, route, 'workflow_verified');
                return [{ operation: 'native_table_tabs', status: 'passed' }];
            } finally {
                active.delete(page);
                page.off('pageerror', onError);
            }
        },
    },
];
