<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Filament\Facades\Filament;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Tests\TestCase;

class ManifestPermissionBaselineTest extends TestCase
{
    public function test_permission_baselines_only_include_current_canonical_identifiers(): void
    {
        $expected = json_decode(file_get_contents(module_path('IAM', 'tests/Fixtures/permission-baselines.json')), true, flags: JSON_THROW_ON_ERROR);
        $catalogue = app(ShieldPermissionCatalogue::class);

        foreach ($expected as $scope => $names) {
            self::assertEqualsCanonicalizing($names, $catalogue->baselineFor($scope));
        }

        self::assertNull(config('tenant.foundation_permissions'));
        self::assertNull(config('tenant.central_permissions'));
        self::assertNull(config('iam.resource_identifiers'));
    }

    public function test_every_registered_panel_surface_has_a_manifest_permission_definition(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);

        foreach (Filament::getPanels() as $panel) {
            foreach ([
                'resources' => $panel->getResources(),
                'pages' => $panel->getPages(),
                'widgets' => $panel->getWidgets(),
            ] as $kind => $classes) {
                foreach ($classes as $class) {
                    $class = is_object($class) ? $class->widget : $class;
                    self::assertTrue($catalogue->definition($class, $kind) !== null || $catalogue->usesCustomAccess($class, $kind), $panel->getId() . ':' . $class);
                }
            }
        }
    }

    public function test_panel_catalogues_keep_central_and_external_abilities_out_of_tenant_assignment(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $names = $catalogue->forPanels(['insure360', 'tenant', 'cms'], $catalogue->modules());
        self::assertContains('view_any_user', $names);
        self::assertContains('inspect_authorization', $names);
        self::assertContains('page_AuthorizationInspector', $names);
        self::assertNotContains('page_TenantAuthorizationInspector', $names);
        self::assertContains('scope_all_records', $names);
        self::assertNotContains('assign_super_admin', $names);
        self::assertNotContains('view_any_tenant', $names);
        self::assertNotContains('page_PlatformSettings', $names);
        self::assertNotContains('view_any_portal::motor::policy', $names);
    }

    public function test_custom_permission_labels_and_groups_resolve_from_module_translations(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);

        foreach (array_keys(Filament::getPanels()) as $panel) {
            foreach ($catalogue->customDefinitionsForPanel($panel) as $entry) {
                foreach (['label', 'group'] as $field) {
                    self::assertNotEmpty($entry[$field]);
                    self::assertStringNotContainsString('::', $entry[$field]);
                }
            }
        }
    }
}
