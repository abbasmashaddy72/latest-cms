<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Tests\TestCase;

class PermissionConsolidationTest extends TestCase
{
    public function test_reviewed_obsolete_permissions_are_not_regenerated(): void
    {
        $review = json_decode(
            file_get_contents(module_path('IAM', 'tests/Fixtures/permission-consolidation-removals-2026-10-19.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $catalogue = app(ShieldPermissionCatalogue::class);

        foreach ($review['reviewed'] as $module => $removed) {
            $effective = $catalogue->forModule($module);
            $declared = $catalogue->declaredForModule($module);

            foreach ($removed as $name) {
                if ($module === 'incore' && $name === 'view_intermediary::code') {
                    continue;
                }

                self::assertNotContains($name, $declared, "Obsolete declaration {$module}:{$name}");
                self::assertNotContains($name, $effective, "Obsolete effective grant {$module}:{$name}");
            }
        }
    }

    public function test_all_current_baselines_reference_declared_permissions(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $all = [];

        foreach ($catalogue->modules() as $module) {
            $all[$module] = $catalogue->forModule($module);
        }

        foreach (['central', 'tenant'] as $scope) {
            self::assertSame(
                array_values(array_unique($catalogue->baselineFor($scope))),
                $catalogue->baselineFor($scope),
            );

            foreach (config('insure360-shield.modules', []) as $module => $definition) {
                foreach ($definition['baselines'][$scope] ?? [] as $name) {
                    self::assertContains($name, $all[$module], "Invalid {$scope} baseline {$module}:{$name}");
                }
            }
        }
    }

    public function test_comms_custom_permissions_use_current_record_scopes(): void
    {
        $manifest = json_decode(
            file_get_contents(module_path('Comms', 'module.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $actual = array_column($manifest['custom_permissions'], 'name');

        self::assertEqualsCanonicalizing([
            'view_email_configuration',
            'edit_email_configuration',
            'test_email_configuration',
            'manage_manager_reports',
            'view_manager_reports',
            'replay_comms_delivery',
            'create_event_campaign',
            'delete_event_campaign',
            'trigger_event_campaign',
            'update_event_campaign',
            'view_event_campaign',
            'view_any_event_campaign',
            'create_dlt_template',
            'delete_dlt_template',
            'update_dlt_template',
            'view_dlt_template',
            'view_any_dlt_template',
        ], $actual);
        foreach ([
            'force_delete_any_message::automation',
            'force_delete_message::automation',
            'reorder_message::automation',
            'replicate_message::automation',
            'restore_any_message::automation',
        ] as $retiredPermission) {
            self::assertNotContains($retiredPermission, $actual);
        }
        self::assertNotContains('Modules\\Comms\\Filament\\Resources\\MessageAutomationResource', array_column($manifest['surfaces']['resources'], 'class'));
        self::assertNotContains('Modules\\Comms\\Filament\\Resources\\SmsTemplateResource', array_column($manifest['surfaces']['resources'], 'class'));
    }

    public function test_existing_reporting_manager_scope_is_manifest_owned_and_tenant_only(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        self::assertContains('assign_reporting_manager', $catalogue->declaredForModule('hrm'));
        self::assertArrayHasKey('assign_reporting_manager', $catalogue->customForPanel('insure360'));
        self::assertArrayNotHasKey('assign_reporting_manager', $catalogue->customForPanel('central'));
    }

    public function test_tenant_central_baseline_uses_canonical_resource_identifiers(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $central = $catalogue->baselineFor('central');

        self::assertContains('view_any_central::checkout::session', $central);
        self::assertContains('create_central::plan', $central);
        self::assertContains('create_central::subscription', $central);
        self::assertNotContains('view_checkout::session', $central);
        self::assertNotContains('create_plan', $central);
        self::assertNotContains('delete_central::subscription', $central);
    }

    public function test_critical_cross_guard_permissions_remain_isolated(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $tenant = $catalogue->forPanels(['insure360', 'tenant', 'cms'], $catalogue->modules());
        $central = $catalogue->forPanels(['central'], $catalogue->modules());

        self::assertNotContains('assign_super_admin', $tenant);
        self::assertNotContains('view_any_tenant', $tenant);
        self::assertContains('assign_super_admin', $central);
        self::assertContains('view_any_tenant', $central);
        self::assertContains('edit_email_configuration', $tenant);
        self::assertContains('manage_tenant_modules', $tenant);
    }
}
