<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\AI\Filament\Central\Pages\CreditTransactions;
use Modules\API\Filament\Central\Resources\Credentials\CredentialResource;
use Modules\API\Models\Credential;
use Modules\API\Policies\CredentialPolicy;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\IAM\Authorization\CentralActorCapabilities;
use Modules\IAM\Authorization\IndexedPermissionRegistrar;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\Permission as ContextualPermission;
use Modules\IAM\Models\Role;
use Modules\Tenant\Models\Tenant;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class CentralActorCapabilitiesTest extends TestCase
{
    use CommercialFixtures;

    public function test_named_permission_lookup_respects_guards_and_changes_to_the_registrar(): void
    {
        $name = 'reviewed_runtime_permission';
        ContextualPermission::findOrCreate($name, 'web');
        ContextualPermission::findOrCreate($name, 'tenant');
        $registrar = app(PermissionRegistrar::class);
        self::assertInstanceOf(IndexedPermissionRegistrar::class, $registrar);

        $central = ContextualPermission::findByName($name, 'web');
        $tenant = ContextualPermission::findByName($name, 'tenant');
        self::assertNotSame($central->getKey(), $tenant->getKey());
        self::assertSame($central, ContextualPermission::findByName($name, 'web'));

        $central->name = 'reviewed_renamed_permission';
        self::assertSame($central, ContextualPermission::findByName($central->name, 'web'));
        self::assertSame($tenant, ContextualPermission::findByName($name, 'tenant'));

        $registrar->clearPermissionsCollection();
        self::assertSame($name, ContextualPermission::findByName($name, 'web')->name);
        $missing = ['name' => 'reviewed_created_permission', 'guard_name' => 'web'];
        self::assertTrue($registrar->getPermissions($missing, true)->isEmpty());
        $created = ContextualPermission::findOrCreate($missing['name'], $missing['guard_name']);
        self::assertSame($created->getKey(), ContextualPermission::findByName($missing['name'], 'web')->getKey());
    }

    public function test_current_central_grants_are_rechecked_without_a_tenant_permission_cache(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $permission = Permission::findOrCreate('edit_email_configuration', 'web');
        $actor->givePermissionTo($permission);
        tenancy()->tenant = new Tenant(['id' => 'capability-fixture', 'is_active' => true]);
        tenancy()->initialized = true;

        try {
            $service = app(CentralActorCapabilities::class);
            self::assertTrue($service->allows($actor, 'edit_email_configuration'));
            DB::connection(config('tenancy.database.central_connection'))
                ->table(config('permission.table_names.model_has_permissions'))
                ->where('model_id', $actor->id)
                ->where('permission_id', $permission->id)
                ->delete();
            self::assertFalse($service->allows($actor, 'edit_email_configuration'));
        } finally {
            tenancy()->initialized = false;
            tenancy()->tenant = null;
        }
    }

    public function test_inherited_web_grants_are_supported_and_inactive_actors_are_denied(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $role = Role::create(['name' => 'Reviewed central operator', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::findOrCreate('edit_email_configuration', 'web'));
        $actor->assignRole($role);
        $service = app(CentralActorCapabilities::class);
        self::assertTrue($service->allows($actor, 'edit_email_configuration'));
        CentralUser::whereKey($actor->id)->update(['is_active' => false]);
        self::assertFalse($service->allows($actor, 'edit_email_configuration'));
    }

    public function test_central_ai_dashboard_uses_its_manifest_page_permission_and_rechecks_revocation(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, ['is_active' => true]);
        $this->actingAs($actor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $page = CreditTransactions::class;
        self::assertFalse($page::canAccess());

        $obsolete = Permission::findOrCreate('page_CentralAICreditsDashboard', 'web');
        $actor->givePermissionTo($obsolete);
        self::assertFalse($page::canAccess());
        $actor->revokePermissionTo($obsolete);

        $permission = Permission::findOrCreate('page_AICreditsDashboard', 'web');
        $actor->givePermissionTo($permission);
        self::assertTrue($page::canAccess());
        $actor->revokePermissionTo($permission);
        self::assertFalse($page::canAccess());
    }

    public function test_api_credentials_separate_read_and_manage_permissions(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, ['is_active' => true]);
        $this->actingAs($actor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('central'));

        self::assertInstanceOf(CredentialPolicy::class, Gate::getPolicyFor(Credential::class));
        self::assertFalse(CredentialResource::canViewAny());

        $actor->givePermissionTo(Permission::findOrCreate('view_api', 'web'));
        self::assertTrue(CredentialResource::canViewAny());
        self::assertFalse(CredentialResource::canCreate());

        $actor->givePermissionTo(Permission::findOrCreate('manage_api_credentials', 'web'));
        self::assertTrue(CredentialResource::canCreate());
        $actor->revokePermissionTo('manage_api_credentials');
        self::assertFalse(CredentialResource::canCreate());

        Filament::setCurrentPanel(Filament::getPanel('insure360'));
        self::assertFalse(CredentialResource::canViewAny());
    }
}
