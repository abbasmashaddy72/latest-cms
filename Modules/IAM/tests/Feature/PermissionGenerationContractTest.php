<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\AI\Filament\Central\Pages\CreditTransactions;
use Modules\Base\Contracts\ResourcePermissionNames;
use Modules\Comms\Filament\Resources\CampaignResource;
use Modules\Filament\Resources\AuthorizedResource;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\IAM\Authorization\ShieldResourcePermission;
use Modules\InCore\Filament\Resources\IntermediaryCodeResource;
use Modules\Tenant\Filament\Central\Resources\ModuleResource;
use Modules\Tenant\Filament\Central\Resources\TenantResource;
use Modules\Tenant\Filament\Resources\EntitledResource;
use ReflectionMethod;
use Rmsramos\Activitylog\Resources\Activitylog\ActivitylogResource;
use Tests\TestCase;

class PermissionGenerationContractTest extends TestCase
{
    public function test_verified_legacy_module_and_activity_identifiers_keep_their_existing_grants(): void
    {
        $names = app(ResourcePermissionNames::class);

        self::assertSame('view_any_module', $names->permission(ModuleResource::class, 'view_any'));
        self::assertSame('view_activity', $names->permission(ActivitylogResource::class, 'view'));
    }

    public function test_central_tenant_resource_retains_grants_used_by_tenant_services(): void
    {
        self::assertSame('view_any_tenant', ShieldResourcePermission::name(TenantResource::class, 'view_any'));
        self::assertSame('update_tenant', ShieldResourcePermission::name(TenantResource::class, 'update'));
        self::assertSame('impersonate_tenant', ShieldResourcePermission::name(TenantResource::class, 'impersonate'));
    }

    public function test_historical_permission_catalogues_only_have_reviewed_owner_namespace_and_addition_changes(): void
    {
        $snapshots = json_decode(file_get_contents(module_path('IAM', 'tests/Fixtures/shield-permission-legacy-hashes.json')), true, flags: JSON_THROW_ON_ERROR);
        $catalogue = app(ShieldPermissionCatalogue::class);
        $manifestAdditions = json_decode(file_get_contents(module_path('IAM', 'tests/Fixtures/manifest-permission-additions-2026-10-19.json')), true, flags: JSON_THROW_ON_ERROR);
        $reviewedCleanup = json_decode(file_get_contents(module_path('IAM', 'tests/Fixtures/permission-consolidation-removals-2026-10-19.json')), true, flags: JSON_THROW_ON_ERROR);
        $currentAdditions = json_decode(file_get_contents(module_path('IAM', 'tests/Fixtures/reviewed-permission-additions-2026-10-28.json')), true, flags: JSON_THROW_ON_ERROR);
        $reviewedChanges = json_decode(file_get_contents(module_path('IAM', 'tests/Fixtures/reviewed-effective-grant-changes-2026-10-28.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($currentAdditions as $module => $names) {
            $manifestAdditions[$module] = [...($manifestAdditions[$module] ?? []), ...$names];
        }

        $retiredAdditions = [
            'cms' => [
                'create_form::submission',
                'delete_any_form::definition',
                'delete_any_form::submission',
                'delete_form::definition',
                'delete_form::submission',
                'force_delete_any_form::definition',
                'force_delete_any_form::submission',
                'force_delete_form::definition',
                'force_delete_form::submission',
                'reorder_form::definition',
                'reorder_form::submission',
                'replicate_form::definition',
                'replicate_form::submission',
                'restore_any_form::definition',
                'restore_any_form::submission',
                'restore_form::definition',
                'restore_form::submission',
            ],
            'tenant' => [
                'delete_any_tenant',
                'delete_tenant',
                'force_delete_any_tenant',
                'force_delete_tenant',
                'restore_any_tenant',
                'restore_tenant',
            ],
        ];

        foreach ($snapshots as $module => $snapshot) {
            $keys = $catalogue->declaredForModule($module);

            if ($module === 'comms') {
                foreach (config('insure360-shield.modules.comms.permission_migrations', []) as $old => $new) {
                    self::assertNotContains($old, $keys);

                    if ($new !== null) {
                        self::assertContains($new, $keys);
                        $keys = array_values(array_diff($keys, [$new]));
                    }
                    $keys[] = $old;
                }
            }

            if ($module === 'cms') {
                $retiredBlockTypeAbilities = [
                    'create_block::type',
                    'delete_block::type',
                    'delete_any_block::type',
                    'force_delete_block::type',
                    'force_delete_any_block::type',
                    'reorder_block::type',
                    'replicate_block::type',
                    'restore_block::type',
                    'restore_any_block::type',
                ];

                foreach ($retiredBlockTypeAbilities as $ability) {
                    self::assertNotContains($ability, $keys);
                }
                $keys = [...$keys, ...$retiredBlockTypeAbilities];
            }

            // Reviewed removals must stay retired. Immutable historical hashes
            // are reconciled below without restoring obsolete runtime grants.
            foreach ($reviewedCleanup['reviewed'][$module] ?? [] as $removed) {
                if ($module === 'incore' && $removed === 'view_intermediary::code') {
                    self::assertContains($removed, $catalogue->resourcePermissions(IntermediaryCodeResource::class));

                    continue;
                }
                self::assertNotContains($removed, $keys, "Obsolete {$module} permission was reintroduced: {$removed}");
            }

            // These existing config/discovered grants were moved into module.json.
            // Pin every addition and retain the immutable pre-migration hashes.
            foreach ($retiredAdditions[$module] ?? [] as $name) {
                self::assertNotContains($name, $keys, "Unsupported {$module} operation was reintroduced: {$name}");
            }

            foreach (array_diff($manifestAdditions[$module] ?? [], $retiredAdditions[$module] ?? []) as $name) {
                self::assertContains($name, $keys, $module);
            }
            $keys = array_values(array_diff($keys, $manifestAdditions[$module] ?? []));
            $keys = array_values(array_unique([
                ...$keys,
                ...($reviewedCleanup['legacy_snapshot'][$module] ?? []),
            ]));

            // Contextual Transaction prefixes were provided by the resource
            // class in Old; their manifest entries are new explicit metadata.
            $keys = array_values(array_diff($keys, $module === 'acct' ? [
                'policy_transaction',
                'related_transaction',
            ] : []));

            // Keep this historical snapshot immutable. These Comms names were
            // intentionally replaced during the fresh-database Email Settings
            // View/Edit refactor. Normalize only for legacy comparison; this
            // does not migrate permissions already stored in a live database.
            if ($module === 'comms') {
                $reviewedRenames = [
                    'edit_email_configuration' => 'manage_email_connections',
                    'test_email_configuration' => 'test_email_connection',
                ];

                self::assertContains('view_email_configuration', $keys);

                foreach ($reviewedRenames as $current => $historical) {
                    self::assertContains($current, $keys);
                    self::assertNotContains($historical, $keys);
                }

                $keys = array_map(
                    static fn (string $key): string => $reviewedRenames[$key] ?? $key,
                    $keys,
                );

                // Reconstruct the retired SMS Header abilities solely for the frozen
                // historical hash comparison. No runtime grants are restored.
                $retiredHeaderAbilities = [
                    'create_sms_header',
                    'delete_sms_header',
                    'delete_any_sms_header',
                    'force_delete_sms_header',
                    'force_delete_any_sms_header',
                    'restore_sms_header',
                    'restore_any_sms_header',
                    'update_sms_header',
                    'view_sms_header',
                    'view_any_sms_header',
                ];

                foreach ($retiredHeaderAbilities as $ability) {
                    self::assertNotContains($ability, $keys);
                }
                $keys = array_values(array_unique([...$keys, ...$retiredHeaderAbilities]));
            }

            // Exclude reviewed additions from the frozen historical catalogue.
            $additional = [
                'ai' => [
                    'manage_ai_provider',
                    'page_CreditProfitLossReport',
                    'view_ai_monitor',
                    'view_ai_profit_loss',
                    'view_ai_usage',
                ],
                'cms' => ['widget_PublishingHealth'],
                'crm' => ['page_LeadPerformanceReport'],
                'comms' => [
                    'page_CommsOperations',
                    'restore_sms_header',
                    'restore_any_sms_header',
                    'force_delete_sms_header',
                    'force_delete_any_sms_header',
                    'view_email_configuration',
                ],
                'iam' => ['page_AuthorizationInspector'],
                'incore' => [
                    'export_old::policy',
                    'page_PolicyFinancialReport',
                    'widget_TableTdsOverview',
                    'page_LobComparisonReport',
                    'page_PolicyBusinessReport',
                    'view_any_intermediary::code',
                    'view_intermediary::code',
                    'create_intermediary::code',
                    'update_intermediary::code',
                    'delete_intermediary::code',
                    'restore_intermediary::code',
                    'widget_LobComparisonStats',
                    'widget_LobComparisonChart',
                    'widget_LobComparisonTable',
                    'widget_LobPolicyComparisonChart',
                    'widget_LobCollectionsComparisonChart',
                    'widget_LobRenewalComparisonChart',
                    'widget_LobCommissionComparisonChart',
                    'widget_LobPremiumShareChart',
                    'widget_PolicyBusinessTrend',
                    'page_CommissionGridMappings',
                    'page_CommissionGridVisualInspector',
                ],
                'tenant' => ['export_tenant_data', 'import_tenant_data'],
            ];
            foreach ($additional[$module] ?? [] as $addition) {
                self::assertContains($addition, $keys, $module);
            }
            $keys = array_values(array_diff($keys, $additional[$module] ?? []));
            $retiredDashboard = [
                'motor' => 'page_MotorDashboard',
                'health' => 'page_HealthDashboard',
                'life' => 'page_LifeDashboard',
                'sme' => 'page_SmeDashboard',
            ][$module] ?? null;
            if ($retiredDashboard !== null) {
                self::assertNotContains($retiredDashboard, $catalogue->declaredForModule($module));
                self::assertSame('page_Dashboard', config('insure360-shield.modules.' . $module . '.permission_migrations.' . $retiredDashboard));
                $keys[] = $retiredDashboard;
            }

            if ($module === 'iam') {
                self::assertContains('page_TenantSettings', $catalogue->forModule('tenant'));
                $keys[] = 'page_TenantSettings';
            }

            if ($module === 'incore') {
                self::assertSame('page_Dashboard', config('insure360-shield.modules.incore.permission_migrations.page_OverallDashboard'));
                self::assertNotContains('page_BasePolicyDashboard', $keys);
                $keys[] = 'page_BasePolicyDashboard';
                $keys = array_map(static fn (string $key): string => $key === 'page_Dashboard' ? 'page_OverallDashboard' : $key, $keys);
                $keys = array_map(static fn (string $key): string => str_replace([
                    'central::broker::company',
                    'central::insurance::company',
                ], [
                    'broker::company',
                    'insurance::company',
                ], $key), $keys);
            }

            if ($module === 'motor') {
                $keys = array_map(static fn (string $key): string => str_replace([
                    'central::rto::city',
                    'central::rto::state',
                    'central::vehicle::make',
                    'central::vehicle::model',
                ], [
                    'rto::city',
                    'rto::state',
                    'vehicle::make',
                    'vehicle::model',
                ], $key), $keys);
            }

            foreach ($reviewedChanges[$module]['removed'] ?? [] as $retired) {
                if (str_starts_with($retired, 'widget_')) {
                    self::assertNotContains($retired, $catalogue->forModule($module));
                    $keys[] = $retired;
                }
            }

            sort($keys);

            if ($module === 'sme') {
                // The fresh-database SME rename intentionally retired the old
                // non::motor abilities. Retain the immutable historical hash,
                // but independently pin the reviewed current permission set.
                self::assertSame('72cbcb6174b6a1110610b5b4fe5264b0e0c6376a8a87b232f328124e8700bd37', $snapshot['sha256']);
                self::assertCount($snapshot['count'], $keys, $module . ': ' . implode(', ', $keys));

                $resourceKeys = array_values(array_filter(
                    $keys,
                    static fn (string $key): bool => str_contains($key, '::'),
                ));
                self::assertNotEmpty($resourceKeys);

                foreach ($keys as $key) {
                    self::assertStringNotContainsString('non::motor', $key);
                }

                foreach ($resourceKeys as $key) {
                    self::assertStringContainsString('_sme::', $key);
                }

                self::assertSame(
                    '63b3751fc18ca53eb19f2051babf99e8096865ac4f1e793f926f2e7a763ce819',
                    hash('sha256', implode("\n", $keys)),
                    'Reviewed SME permission catalogue after the non::motor -> sme rename',
                );

                continue;
            }

            self::assertCount($snapshot['count'], $keys, $module . ': ' . implode(', ', $keys));
            self::assertSame($snapshot['sha256'], hash('sha256', implode("\n", $keys)), $module);
        }
    }

    public function test_resource_inheritance_has_one_shared_shield_implementation(): void
    {
        self::assertSame(AuthorizedResource::class, (new ReflectionMethod(EntitledResource::class, 'getPermissionPrefixes'))->getDeclaringClass()->getName());
        self::assertSame(AuthorizedResource::class, get_parent_class(EntitledResource::class));
        self::assertContains('view', config('filament-shield.resources.manage.' . ActivitylogResource::class));
        self::assertSame(ActivitylogResource::class, config('filament-activitylog.resources.resource'));
    }

    public function test_ai_dashboard_key_stays_stable_and_tenant_dashboard_uses_current_key(): void
    {
        $class = CreditTransactions::class;
        $method = new ReflectionMethod($class, 'getPermissionName');
        self::assertSame('page_AICreditsDashboard', $method->invoke(null));
        self::assertSame('page_AICreditsDashboard', config('insure360-shield.legacy_page_permissions.' . $class));
        self::assertContains('page_Dashboard', app(ShieldPermissionCatalogue::class)->forModule('incore'));
    }

    public function test_campaign_resource_only_registers_supported_crud_permissions(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $resource = CampaignResource::class;
        $supported = ['view', 'view_any', 'create', 'update', 'delete'];

        self::assertSame($supported, $catalogue->resourceDefinition($resource)['prefixes']);
        self::assertSame($supported, $catalogue->prefixes($resource));
        self::assertSame($supported, $resource::getPermissionPrefixes());
        self::assertContains('view_any_campaign', $catalogue->resourcePermissions($resource));
        self::assertContains('view_any_campaign', $catalogue->forModule('comms'));
        self::assertContains('view_any_campaign', $catalogue->declaredForModule('comms'));
        self::assertNotContains('restore_campaign', $catalogue->forModule('comms'));
        self::assertNotContains('reorder_campaign', $catalogue->forModule('comms'));
    }

    public function test_generator_rejects_invalid_arguments_without_database_writes(): void
    {
        self::assertSame(2, Artisan::call('permissions:generate', ['--scope' => 'invalid']));
        self::assertSame(2, Artisan::call('permissions:generate', ['--scope' => 'central', '--tenant' => 'not-a-tenant']));
        self::assertSame(2, Artisan::call('permissions:generate', ['--scope' => 'central', '--module' => 'NotAnInsure360Module']));
    }
}
