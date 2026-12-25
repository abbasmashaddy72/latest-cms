<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Unit;

use BezhanSalleh\FilamentShield\Commands\SuperAdminCommand;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Facades\Filament;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\IAM\Filament\Resources\RoleResource;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\IAM\Policies\UserPolicy;
use Modules\IAM\Shield\OwnedShieldPlugin;
use Modules\InMotor\Policies\VehiclePolicy;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ShieldCompatibilityContractTest extends TestCase
{
    public function test_published_configuration_matches_installed_shield_schema_and_preserves_security_choices(): void
    {
        $vendor = require base_path('vendor/bezhansalleh/filament-shield/config/filament-shield.php');
        $owned = require base_path('config/filament-shield.php');
        self::assertEqualsCanonicalizing(array_keys($vendor), array_keys($owned));
        foreach ($vendor as $key => $values) {
            if (is_array($values) && ! array_is_list($values)) {
                self::assertEqualsCanonicalizing(array_keys($values), array_keys($owned[$key]), $key);
            }
        }
        self::assertSame('permissions', Utils::getGeneratorOption());
        self::assertFalse(Utils::isSuperAdminDefinedViaGate());
        self::assertSame('Super Admin', Utils::getSuperAdminName());
        self::assertFalse(Utils::isPanelUserRoleEnabled());
        self::assertTrue(Utils::isCustomPermissionTabEnabled());
        self::assertTrue((new ReflectionClass(Utils::getAuthProviderFQCN()))->isInstantiable());
        self::assertFalse(config('filament-shield.register_role_policy'));
    }

    public function test_native_shield_resource_permissions_use_the_manifest_methods_without_extra_crud_grants(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $native = FilamentShield::getResources()[RoleResource::class]['permissions'];
        self::assertEqualsCanonicalizing(
            app(ShieldPermissionCatalogue::class)->resourcePermissions(RoleResource::class),
            array_column($native, 'key'),
        );
        self::assertArrayNotHasKey('restore', $native);
        self::assertArrayNotHasKey('forceDelete', $native);
    }

    public function test_role_resource_honors_installed_plugin_presentation_api(): void
    {
        $panel = Filament::getPanel('central');
        Filament::setCurrentPanel($panel);
        $plugin = $panel->getPlugin('filament-shield');
        self::assertSame(13, RoleResource::getNavigationSort());
        self::assertNull(RoleResource::getNavigationBadge());
        self::assertFalse(RoleResource::canGloballySearch());
        $plugin->navigationSort(37)->navigationBadge('fixture')->navigationGroup('Reviewed IAM')->registerNavigation(false);
        self::assertSame(37, RoleResource::getNavigationSort());
        self::assertSame('fixture', RoleResource::getNavigationBadge());
        self::assertSame('Reviewed IAM', RoleResource::getNavigationGroup());
        self::assertFalse(RoleResource::shouldRegisterNavigation());
    }

    public function test_native_super_admin_command_resolves_users_from_each_panels_guard_without_writes(): void
    {
        $method = new ReflectionMethod(SuperAdminCommand::class, 'getUserModel');
        foreach (['central' => CentralUser::class, 'insure360' => TenantUser::class] as $panel => $model) {
            Filament::setCurrentPanel(Filament::getPanel($panel));
            $command = app(SuperAdminCommand::class);
            (new ReflectionProperty(SuperAdminCommand::class, 'panel'))->setValue($command, $panel);
            self::assertSame($model, $method->invoke($command));
        }
    }

    public function test_shield_remains_the_existing_authorization_adapter(): void
    {
        self::assertTrue(is_subclass_of(OwnedShieldPlugin::class, FilamentShieldPlugin::class));
        self::assertTrue(is_subclass_of(UserPolicy::class, AbstractShieldResourcePolicy::class));
        self::assertContains(ShieldCrudAbilities::class, class_uses_recursive(VehiclePolicy::class));
        self::assertInstanceOf(ShieldPermissionCatalogue::class, app(ShieldPermissionCatalogue::class));
        self::assertTrue(class_exists(Permission::class));
    }
}
