<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Acct\Filament\Resources\PaymentMethodResource;
use Modules\Base\Contracts\ResourcePermissionNames;
use Modules\HRM\Filament\Resources\OrganizationPositionResource;
use Modules\IAM\Authorization\PermissionIdentifier;
use Modules\IAM\Filament\Resources\RoleResource;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\IAM\Policies\RolePolicy;
use Modules\InCore\Filament\Resources\BrokerCompanyResource;
use Modules\InMotor\Filament\Resources\MotorPolicyResource;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShieldContractTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['activitylog.enabled' => false]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }

    public function test_locked_hook_discovers_real_resources_with_unique_identifiers_and_preserved_permission_keys(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $identifier = app(PermissionIdentifier::class)->forResource(OrganizationPositionResource::class);
        self::assertSame('organization::position', $identifier);
        $options = RoleResource::getResourcePermissionOptions(['fqcn' => OrganizationPositionResource::class, 'resource' => $identifier]);
        self::assertArrayHasKey('assign_organization_position', $options);
        self::assertArrayHasKey('view_organization_position', $options);
        self::assertNotContains('export', UserResource::getPermissionPrefixes());
        $ids = [
            app(PermissionIdentifier::class)->forResource(MotorPolicyResource::class),
            app(PermissionIdentifier::class)->forResource(\Modules\Portal\Filament\Resources\MotorPolicyResource::class),
            app(PermissionIdentifier::class)->forResource(BrokerCompanyResource::class),
            app(PermissionIdentifier::class)->forResource(\Modules\InCore\Filament\Central\Resources\BrokerCompanyResource::class),
        ];
        self::assertCount(4, array_unique($ids));
        self::assertNotEmpty(FilamentShield::getResources());
        self::assertArrayHasKey('assign_super_admin', RoleResource::getCustomPermissionOptions());
        self::assertArrayNotHasKey('manage_website_settings', RoleResource::getCustomPermissionOptions());
    }

    public function test_crafted_custom_permission_from_another_panel_is_rejected(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $this->expectException(ValidationException::class);
        RoleResource::selectedPermissionNames(['custom_permissions' => ['manage_website_settings']]);
    }

    public function test_unreviewed_identifier_collision_fails_closed(): void
    {
        $identifiers = app(PermissionIdentifier::class);
        self::assertSame('sample', $identifiers->forResource('Modules\\Alpha\\SampleResource'));
        $this->expectException(LogicException::class);
        $identifiers->forResource('Modules\\Beta\\SampleResource');
    }

    public function test_resource_permission_names_match_shield_generated_identifiers(): void
    {
        $names = app(ResourcePermissionNames::class);
        self::assertSame('view_any_broker::company', $names->permission(BrokerCompanyResource::class, 'view_any'));
        self::assertSame('view_organization_position', $names->permission(OrganizationPositionResource::class, 'view'));
        self::assertContains('view_any', PaymentMethodResource::getPermissionPrefixes());
        self::assertInstanceOf(RolePolicy::class, Gate::getPolicyFor(Role::class));
    }
}
