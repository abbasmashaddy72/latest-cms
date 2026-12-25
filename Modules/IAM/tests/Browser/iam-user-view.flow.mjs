import fs from 'node:fs';
import path from 'node:path';
import { createHash, randomUUID } from 'node:crypto';
import { openWorkflowPage, recordPageFlow } from '../../../../scripts/browser/workflow-support.mjs';

export async function iamUserView(page, scope, env, output) {
    if (!scope.tenantKey || !scope.enabledModules?.includes('iam'))
        throw new Error('User View requires an isolated tenant with IAM entitlement');
    const domain = scope.tenantDomains?.[0];
    if (!domain?.startsWith('browser-readiness-')) {
        const actorId = scope.testIdentity?.id;
        const viewRoute = scope.routes.find((route) => route.name.endsWith('users.view'));
        if (!viewRoute || !Number.isInteger(actorId))
            throw new Error('An authorized existing tenant user and registered view route are required');
        const viewUrl = viewRoute.uri.replace('{record}', String(actorId));
        await openWorkflowPage(page, `${scope.origin.replace(/\/$/, '')}${viewUrl}`);
        await page.locator('.fi-header-heading').waitFor({ state: 'visible', timeout: 30000 });
        await page.locator('.fi-ta-table').first().waitFor({ state: 'visible', timeout: 30000 });
        await recordPageFlow(page, output, scope, viewRoute, 'authorized_user_view_inspected');
        return [
            {
                operation: 'view_authorized_user_and_authentication_logs',
                workflow: 'iam-user-view',
                url: page.url(),
                viewport: page.viewportSize(),
                timestamp: new Date().toISOString(),
                status: 'passed',
                fixture: 'read-only view of the authorized existing tenant administrator',
            },
        ];
    }

    const fixtureDirectory = path.join(process.cwd(), 'storage/framework/testing/browser-fixtures');
    const fixtureFile = fs
        .readdirSync(fixtureDirectory, { withFileTypes: true })
        .filter(
            (entry) => entry.isDirectory() && !fs.lstatSync(path.join(fixtureDirectory, entry.name)).isSymbolicLink(),
        )
        .map((entry) => path.join(fixtureDirectory, entry.name, 'auth.json'))
        .find((file) => {
            try {
                return (
                    !fs.lstatSync(file).isSymbolicLink() && JSON.parse(fs.readFileSync(file, 'utf8')).domain === domain
                );
            } catch {
                return false;
            }
        });
    if (!fixtureFile) throw new Error('Private synthetic user fixture is unavailable for this tenant');

    const fixture = JSON.parse(fs.readFileSync(fixtureFile, 'utf8'));
    const viewRoute = scope.routes.find((route) => route.name.endsWith('users.view'));
    if (!viewRoute || !Number.isInteger(fixture.user_id))
        throw new Error('Tenant User View route or fixture ID is missing');

    const viewUrl = viewRoute.uri.replace('{record}', String(fixture.user_id));
    await openWorkflowPage(page, `${scope.origin.replace(/\/$/, '')}${viewUrl}`);
    const title = page.getByRole('heading', { name: 'View Browser Readiness Test User', exact: true });
    await title.waitFor({ state: 'visible', timeout: 30000 });
    await page.locator('.fi-ta-table').first().waitFor({ state: 'visible', timeout: 30000 });
    await recordPageFlow(page, output, scope, viewRoute, 'user_view_opened');

    return [
        {
            operation: 'view_fixture_user_and_authentication_logs',
            workflow: 'iam-user-view',
            url: page.url(),
            viewport: page.viewportSize(),
            timestamp: new Date().toISOString(),
            status: 'passed',
            fixture: 'private dedicated tenant test identity',
        },
    ];
}

export const browserFlows = [
    {
        id: 'iam-user-view',
        panel: 'insure360',
        module: 'iam',
        route: 'users.index',
        operations: ['open_fixture_user', 'render_authentication_logs_relation'],
        order: 3,
        execute: iamUserView,
    },
];
