<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Tests\TestCase;

class ModuleShieldManifestTest extends TestCase
{
    public function test_every_module_manifest_owns_its_shield_catalogue(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        self::assertCount(21, $catalogue->modules());

        foreach (glob(base_path('Modules/*/module.json')) ?: [] as $path) {
            $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $key = $manifest['key'];

            self::assertArrayHasKey('surfaces', $manifest);
            self::assertArrayHasKey('custom_permissions', $manifest);
            self::assertArrayNotHasKey('shield', $manifest);
            self::assertFalse(file_exists(dirname($path) . '/config/shield-permissions.php'));
            self::assertSame(
                $catalogue->forModule($key),
                array_values(array_unique($catalogue->forModule($key))),
            );
        }
    }

    public function test_portal_resource_surfaces_are_scoped_to_external_tenant_panels(): void
    {
        $manifest = json_decode((string) file_get_contents(module_path('Portal', 'module.json')), true, 512, JSON_THROW_ON_ERROR);
        $resources = $manifest['surfaces']['resources'];

        self::assertCount(8, $resources);
        self::assertCount(8, array_unique(array_column($resources, 'class')));

        foreach ($resources as $resource) {
            self::assertSame(['tenant'], $resource['contexts']);
            self::assertEqualsCanonicalizing(['customer', 'sub-agent'], $resource['panels']);
            self::assertSame([], $resource['permissions']['underscored']);
            self::assertNotEmpty($resource['permissions']['prefixes']);
        }
    }

    public function test_custom_permissions_are_owned_by_explicit_panels_only(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        self::assertArrayHasKey('assign_super_admin', $catalogue->customForPanel('central'));
        self::assertArrayNotHasKey('assign_super_admin', $catalogue->customForPanel('insure360'));
        self::assertArrayHasKey('manage_website_settings', $catalogue->customForPanel('cms'));
        self::assertArrayNotHasKey('manage_website_settings', $catalogue->customForPanel('central'));
        self::assertArrayHasKey('manage_dashboard_layout', $catalogue->customForPanel('insure360'));
        self::assertArrayNotHasKey('manage_dashboard_layout', $catalogue->customForPanel('central'));
    }

    public function test_custom_abilities_keep_their_exact_manifest_names(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        self::assertContains('generatePayslip', $catalogue->forModule('hrm'));
        self::assertContains('markPaid', $catalogue->forModule('hrm'));
        self::assertContains('edit_email_configuration', $catalogue->forModule('comms'));
        self::assertContains('view_documentation', $catalogue->forModule('base'));
    }
}
