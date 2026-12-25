import assert from 'node:assert/strict';
import { active, openWorkflowPage, recordPageFlow } from '../../../../scripts/browser/workflow-support.mjs';

async function inspectPresentation(page, scope, env, output, suffix, component, drawer, width) {
    const route = scope.routes.find((item) => item.name.endsWith(suffix));
    assert.ok(route, 'Reviewed Resource route exists');
    await openWorkflowPage(page, scope.origin + route.uri);
    active.set(page, {
        basePath: new URL(page.url()).pathname,
        readOnlyActions: new Map([[component, new Set(['create'])]]),
    });
    const operations = [];
    try {
        await page.locator('.fi-header [wire\\:click="mountAction(\'create\')"]').click();
        const window = page.locator('.fi-modal-window:visible').last();
        await window.waitFor({ timeout: 30000 });
        if (drawer) {
            const id = await page.locator('.fi-page[wire\\:id]').getAttribute('wire:id');
            active.set(page, {
                basePath: new URL(page.url()).pathname,
                readOnlyUpdates: new Map([[component, new Set(['mountedActions.0.data.has_extra_attributes'])]]),
            });
            await page.evaluate(async (id) => {
                const component = window.Livewire.find(id);
                await component.$set('mountedActions.0.data.has_extra_attributes', true, false);
                await component.$refresh();
            }, id);
            active.set(page, {
                basePath: new URL(page.url()).pathname,
                readOnlyActions: new Map([[component, new Set(['create'])]]),
            });
            await page.waitForFunction(() => !!document.querySelector('.fi-modal-slide-over .fi-modal-window'));
        }
        const state = await window.evaluate((element) => ({
            classes: element.className,
            drawer: !!element.closest('.fi-modal-slide-over'),
            width: getComputedStyle(element).maxWidth,
        }));
        assert.equal(state.drawer, drawer, state.classes);
        assert.ok(state.classes.includes(`fi-width-${width}`), state.classes);
        for (const viewport of [390, 768, 1440]) {
            await page.setViewportSize({ width: viewport, height: 1000 });
            for (const dark of [false, true]) {
                await page.evaluate((enabled) => document.documentElement.classList.toggle('dark', enabled), dark);
                const box = await window.boundingBox();
                assert.ok(box && box.x >= -1 && box.width <= viewport + 1);
                const overflow = await window.evaluate((element) => element.scrollWidth - element.clientWidth);
                assert.ok(overflow <= 2, `Modal content overflows by ${overflow}px`);
                operations.push({
                    operation: 'native_action_responsive_presentation',
                    viewport,
                    dark,
                    drawer,
                    width,
                    status: 'passed',
                });
            }
        }
        await page.keyboard.press('Escape');
        await window.waitFor({ state: 'hidden' });
        await recordPageFlow(page, output, scope, route, 'workflow_verified');
    } finally {
        active.delete(page);
    }
    return operations;
}

export const browserFlows = [
    {
        id: 'action-presentation-modal',
        readOnly: true,
        panel: 'insure360',
        module: 'incore',
        route: 'policy-types.index',
        operations: ['native_action_responsive_presentation'],
        order: 6,
        execute: (page, scope, env, output) =>
            inspectPresentation(
                page,
                scope,
                env,
                output,
                'policy-types.index',
                'Modules\\InCore\\Filament\\Resources\\PolicyTypeResource\\Pages\\ManagePolicyTypes',
                false,
                '2xl',
            ),
    },
    {
        id: 'action-presentation-drawer',
        readOnly: true,
        panel: 'insure360',
        module: 'incore',
        route: 'policy-types.index',
        operations: ['native_action_responsive_presentation'],
        order: 6,
        execute: (page, scope, env, output) =>
            inspectPresentation(
                page,
                scope,
                env,
                output,
                'policy-types.index',
                'Modules\\InCore\\Filament\\Resources\\PolicyTypeResource\\Pages\\ManagePolicyTypes',
                true,
                '4xl',
            ),
    },
];
