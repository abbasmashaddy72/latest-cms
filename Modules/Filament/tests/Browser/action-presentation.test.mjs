import test from 'node:test';
import assert from 'node:assert/strict';
import { active, permittedFixtureRequest } from '../../../../scripts/browser/workflow-support.mjs';

test('presentation inspection allows only reviewed modal mounts and closing, never submission or changed form data', () => {
    const page = {};
    const scope = { origin: 'https://tenant.test' };
    active.set(page, {
        basePath: '/insure360/policy-types',
        readOnlyActions: new Map([['ReviewedPage', new Set(['create'])]]),
    });
    const permitted = (method, params = [], updates = {}, name = 'ReviewedPage') =>
        permittedFixtureRequest(
            {
                url: () => scope.origin + '/livewire/update',
                method: () => 'POST',
                postDataJSON: () => ({
                    components: [
                        {
                            snapshot: JSON.stringify({ memo: { name, path: 'insure360/policy-types' } }),
                            updates,
                            calls: [{ method, params }],
                        },
                    ],
                }),
            },
            scope,
            page,
        );
    assert.equal(permitted('mountAction', ['create']), true);
    assert.equal(permitted('unmountAction'), true);
    for (const method of ['callMountedAction', 'create', 'save', 'delete']) assert.equal(permitted(method), false);
    assert.equal(permitted('mountAction', ['delete']), false);
    assert.equal(permitted('mountAction', ['create'], { 'mountedActions.0.data.name': 'Forbidden' }), false);
    assert.equal(permitted('mountAction', ['create'], {}, 'OtherPage'), false);
    active.delete(page);
});
