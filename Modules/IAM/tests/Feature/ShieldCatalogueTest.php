<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use BezhanSalleh\FilamentShield\Contracts\HasShieldPermissions;
use Modules\Acct\Filament\Resources\PaymentMethodResource;
use Modules\Acct\Filament\Resources\TransactionResource;
use Modules\AI\Filament\Central\Pages\AiDashboard;
use Modules\AI\Filament\Central\Pages\AiModels;
use Modules\AI\Filament\Tenant\Pages\CreditsAndUsage;
use Modules\Filament\Resources\AuthorizedResource;
use Modules\HRM\Filament\Resources\OrganizationPositionResource;
use Modules\IAM\Authorization\PermissionIdentifier;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\InCore\Filament\Abstracts\Resources\BasePolicyResource;
use Modules\InCore\Filament\Central\Resources\BrokerCompanyResource;
use Modules\InSME\Filament\Resources\SmePolicyResource;
use Modules\Tenant\Filament\Resources\EntitledResource;
use ReflectionMethod;
use Tests\TestCase;

class ShieldCatalogueTest extends TestCase
{
    public function test_shield_module_catalogue_preserves_existing_custom_and_resource_keys(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);

        self::assertContains('assign_roles_user', $catalogue->forModule('iam'));
        self::assertContains('view_organization_position', $catalogue->forModule('hrm'));
        self::assertContains('payout_reconciliation_sme::policy', $catalogue->forModule('sme'));
        self::assertContains('widget_LeadPipelineWidget', $catalogue->forModule('crm'));
        self::assertContains('page_HRMDashboard', $catalogue->forModule('hrm'));
        self::assertContains('edit_email_configuration', $catalogue->forModule('comms'));
        self::assertNotContains('export', UserResource::getPermissionPrefixes());
        self::assertContains('view_any', OrganizationPositionResource::getPermissionPrefixes());
        self::assertSame('sme::policy', app(PermissionIdentifier::class)->forResource(SmePolicyResource::class));
    }

    public function test_surface_permissions_resolve_explicit_manifest_names_and_reject_missing_bindings(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        self::assertSame('view_ai_monitor', $catalogue->surfacePermission(AiDashboard::class, 'pages'));
        self::assertSame('manage_ai_provider', $catalogue->surfacePermission(AiModels::class, 'pages'));
        self::assertSame('page_AICreditsDashboard', $catalogue->surfacePermission(CreditsAndUsage::class, 'pages'));
        self::assertNull($catalogue->surfacePermission('Modules\\AI\\Filament\\Tenant\\Pages\\AiUsage', 'pages'));
        self::assertNull($catalogue->surfacePermission('Modules\\AI\\Filament\\Pages\\UnregisteredPage', 'pages'));

        config(['insure360-shield.custom_access_surfaces.pages' => [AiDashboard::class => []]]);
        self::assertNull($catalogue->surfacePermission(AiDashboard::class, 'pages'));
        self::assertSame('assign_roles_user', $catalogue->surfacePermission(UserResource::class, 'resources'));
    }

    public function test_entitled_resources_inherit_shield_contract_and_catalogue_prefixes(): void
    {
        self::assertTrue(is_subclass_of(EntitledResource::class, HasShieldPermissions::class));
        self::assertSame(AuthorizedResource::class, (new ReflectionMethod(EntitledResource::class, 'getPermissionPrefixes'))->getDeclaringClass()->getName());

        foreach ([
            PaymentMethodResource::class,
            OrganizationPositionResource::class,
            UserResource::class,
            BasePolicyResource::class,
            BrokerCompanyResource::class,
        ] as $resource) {
            self::assertTrue(is_subclass_of($resource, HasShieldPermissions::class), $resource);
            self::assertSame(AuthorizedResource::class, (new ReflectionMethod($resource, 'getPermissionPrefixes'))->getDeclaringClass()->getName());
            self::assertSame(app(ShieldPermissionCatalogue::class)->prefixes($resource), $resource::getPermissionPrefixes());
        }
    }

    public function test_every_inherited_prefix_resource_is_in_the_effective_module_catalogue(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $defaults = (array) config('insure360-shield.resource_defaults', []);
        self::assertContains('view_any', $defaults);

        foreach ($catalogue->modules() as $module) {
            $resources = config('insure360-shield.modules.' . $module . '.resources', []);

            foreach ($resources as $class => $binding) {
                if (($binding['prefixes'] ?? null) !== []) {
                    continue;
                }

                self::assertSame($defaults, $catalogue->prefixes($class), $class);
                $names = $catalogue->resourcePermissions($class, $binding);
                self::assertNotEmpty($names, $class);

                foreach ($names as $name) {
                    self::assertContains($name, $catalogue->forModule($module), $class);
                }
            }
        }
    }

    public function test_transaction_resource_retains_its_context_dependent_prefix_override(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $names = $catalogue->resourcePermissions(TransactionResource::class);
        self::assertContains('policy_transaction', $names);
        self::assertContains('related_transaction', $names);
        self::assertContains('policy_transaction', $catalogue->forModule('acct'));
        self::assertContains('related_transaction', $catalogue->forModule('acct'));

        self::assertTrue(is_subclass_of(TransactionResource::class, HasShieldPermissions::class));
        self::assertSame(TransactionResource::class, (new ReflectionMethod(TransactionResource::class, 'getPermissionPrefixes'))->getDeclaringClass()->getName());
    }

    public function test_permission_modules_are_unique_and_use_existing_guards(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);

        self::assertCount(21, $catalogue->modules());

        foreach ($catalogue->modules() as $module) {
            $permissions = $catalogue->forModule($module);
            self::assertSame($permissions, array_values(array_unique($permissions)), "Duplicates in {$module}");

            // Tenant owns central resources but no static module permission list.
            if ($module !== 'tenant') {
                self::assertNotEmpty($permissions, "Empty catalogue in {$module}");
            }
        }
    }
}
