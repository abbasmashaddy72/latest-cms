<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Base\Models\Country;
use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\Filament\Central\Resources\CountryResource;
use Modules\HRM\Models\Department;
use Modules\HRM\Models\DepartmentMembership;
use Modules\HRM\Models\OrganizationPosition;
use Modules\HRM\Security\VisibleRecordsScope;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Authorization\AuthorizedBatch;
use Modules\IAM\Authorization\GrantManager;
use Modules\IAM\Authorization\RecordScope;
use Modules\IAM\Authorization\ShieldResourcePermission;
use Modules\IAM\Authorization\UserVisibility;
use Modules\IAM\Contracts\AuthorizationInspector;
use Modules\IAM\Models\AuthorizationScope;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\Permission as ContextualPermission;
use Modules\IAM\Models\Role;
use Modules\IAM\Models\TenantUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

#[Group('slow')]
class AuthorizationBoundaryContractTest extends TestCase
{
    use TenantTestFixtures;

    public static function policyAlternatives(): array
    {
        $cases = [];

        foreach ([
            'view' => [
                'view_organization_position',
                'view_organization',
                'manage_organization',
            ],
            'update' => [
                'update_organization_position',
                'manage_organization_positions',
                'manage_organization',
            ],
            'delete' => [
                'delete_organization_position',
                'manage_organization_positions',
                'manage_organization',
            ],
            'restore' => [
                'restore_organization_position',
                'manage_organization_positions',
                'manage_organization',
            ],
            'assign' => [
                'assign_organization_position',
                'manage_organization',
            ],
            'release' => [
                'release_organization_position',
                'manage_organization',
            ],
            'move' => [
                'move_organization_position',
                'manage_organization',
            ],
        ] as $ability => $permissions) {
            foreach ($permissions as $permission) {
                $cases[$ability . ':' . $permission] = [
                    $ability,
                    $permission,
                ];
            }
        }

        return $cases;
    }

    public function test_the_last_active_client_administrator_cannot_be_removed_or_deactivated(): void
    {
        tenancy()->initialize($this->phaseTenant('AdministratorSafety'));
        Filament::setCurrentPanel(Filament::getPanel('insure360'));
        $role = Role::query()
            ->where('name', config('filament-shield.super_admin.name'))
            ->where('guard_name', 'tenant')
            ->sole();
        $administrator = TenantUser::role($role)->where('is_active', true)->sole();
        $this->grant($administrator, 'assign_roles_user', 'update_user');
        $this->actingAs($administrator, 'tenant');
        self::assertTrue(app(ActorBoundary::class)->allows($administrator), 'Administrator must be active in this Client.');
        self::assertTrue($administrator->can('update_user'));
        self::assertTrue(app(UserVisibility::class)->allows($administrator, $administrator));

        foreach ([
            fn () => $administrator->fresh()->update(['is_active' => false]),
            fn () => $administrator->fresh()->delete(),
            fn () => $administrator->fresh()->removeRole($role),
        ] as $mutation) {
            try {
                $mutation();
                self::fail('Expected the last administrator to be protected.');
            } catch (ValidationException $exception) {
                self::assertSame(__('iam::messages.last_tenant_administrator'), $exception->errors()['roles'][0]);
            }
        }

        try {
            app(GrantManager::class)->assignRoles($administrator, $administrator, []);
            self::fail('Tenant-only permissions must not grant privileged role delegation.');
        } catch (AuthorizationException) {
            self::assertTrue($administrator->fresh()->hasRole($role));
        }

        $successor = TestRecordSeeder::create(TenantUser::class)->assignRole($role);
        self::assertTrue($administrator->fresh()->update(['is_active' => false]));
        self::assertTrue($successor->fresh()->is_active);
        self::assertSame($successor->id, TenantUser::role($role)->where('is_active', true)->sole()->id);
    }

    public function test_inspector_uses_actual_gate_even_when_scope_adapter_allows(): void
    {
        tenancy()->initialize($this->phaseTenant('InspectorGate'));
        $actor = TestRecordSeeder::create(TenantUser::class, []);
        $department = Department::withoutGlobalScope(VisibleRecordsScope::class)->firstOrFail();
        DepartmentMembership::create([
            'user_id' => $actor->id,
            'department_id' => $department->id,
            'is_active' => true,
        ]);
        $record = OrganizationPosition::create([
            'department_id' => $department->id,
            'title' => 'Inspector',
            'code' => 'INSPECT',
            'is_active' => true,
        ]);
        $this->grant($actor, 'inspect_authorization', 'view_organization_position', 'update_organization_position');
        AuthorizationScope::create([
            'user_id' => $actor->id,
            'resource_key' => 'organization_position',
            'scope' => RecordScope::Department,
        ]);
        $this->actingAs($actor, 'tenant');
        $inspector = app(AuthorizationInspector::class);
        $allowed = $inspector->inspect(OrganizationPosition::class, $record->id, 'update', $actor->id);
        self::assertTrue($allowed['allowed']);
        Gate::before(fn ($user, string $ability): ?bool => $user->getKey() === $actor->getKey() && $ability === 'update' ? false : null);
        $denied = $inspector->inspect(OrganizationPosition::class, $record->id, 'update', $actor->id);
        self::assertTrue($denied['scope_allowed']);
        self::assertFalse($denied['allowed']);
        self::assertFalse($denied['decision_consistent']);
        self::assertSame(Gate::forUser($actor)->allows('update', $record), $denied['allowed']);
    }

    public function test_retained_actor_and_record_cannot_cross_same_id_tenant_boundary(): void
    {
        $a = $this->phaseTenant('AuthA');
        $b = $this->phaseTenant('AuthB');
        $central = TestRecordSeeder::create(CentralUser::class, []);
        tenancy()->initialize($a);
        $actor = TenantUser::first();
        self::assertFalse($central->canAccessPanel(Filament::getPanel('insure360')));
        self::assertTrue(app(ActorBoundary::class)->allows($actor));
        $permissionName = 'reviewed_client_context_permission';
        $firstPermission = ContextualPermission::findOrCreate($permissionName, 'tenant');
        self::assertSame($firstPermission->getKey(), ContextualPermission::findByName($permissionName, 'tenant')->getKey());

        tenancy()->end();
        tenancy()->initialize($b);
        $current = TenantUser::first();
        self::assertSame($actor->id, $current->id);
        self::assertFalse(app(ActorBoundary::class)->allows($actor));
        self::assertFalse(app(ActorBoundary::class)->allows($current, $actor));
        ContextualPermission::findOrCreate('reviewed_client_context_offset', 'tenant');
        $secondPermission = ContextualPermission::findOrCreate($permissionName, 'tenant');
        self::assertNotSame($firstPermission->getKey(), $secondPermission->getKey());
        self::assertSame($secondPermission->getKey(), ContextualPermission::findByName($permissionName, 'tenant')->getKey());

        tenancy()->end();
        self::assertFalse(app(ActorBoundary::class)->allows($current));
    }

    #[DataProvider('policyAlternatives')]
    public function test_every_position_capability_alternative_requires_scope(string $ability, string $permission): void
    {
        tenancy()->initialize($this->phaseTenant('Position'));
        $actor = TestRecordSeeder::create(TenantUser::class, []);
        $department = Department::withoutGlobalScope(VisibleRecordsScope::class)->first();
        $other = TestRecordSeeder::create(Department::class, []);
        DepartmentMembership::create([
            'user_id' => $actor->id,
            'department_id' => $department->id,
            'is_active' => true,
        ]);
        $inside = OrganizationPosition::create([
            'department_id' => $department->id,
            'title' => 'Inside',
            'code' => 'IN',
            'is_active' => true,
        ]);
        $outside = OrganizationPosition::create([
            'department_id' => $other->id,
            'title' => 'Outside',
            'code' => 'OUT',
            'is_active' => true,
        ]);
        $this->actingAs($actor, 'tenant');
        $this->grant($actor, $permission);
        AuthorizationScope::create([
            'user_id' => $actor->id,
            'resource_key' => 'organization_position',
            'scope' => RecordScope::Department,
        ]);
        self::assertTrue(Gate::forUser($actor)->allows($ability, $inside));
        self::assertFalse(Gate::forUser($actor)->allows($ability, $outside));
        self::assertSame([$inside->id], OrganizationPosition::pluck('id')->all());
        $actor->revokePermissionTo($permission);
        self::assertFalse(Gate::forUser($actor)->allows($ability, $inside));
    }

    public function test_forged_batch_is_all_or_nothing_and_grants_cannot_escalate(): void
    {
        tenancy()->initialize($this->phaseTenant('Batch'));
        $actor = TestRecordSeeder::create(TenantUser::class, []);
        $other = TestRecordSeeder::create(TenantUser::class, []);
        $this->grant($actor, 'update_user', 'assign_roles_user');
        $this->actingAs($actor, 'tenant');

        try {
            app(AuthorizedBatch::class)->run($actor, 'update', [
                $actor,
                $other,
            ], fn ($records) => $records->each->update(['name' => 'Forged']));
            self::fail('Forged batch accepted.');
        } catch (HttpException|AuthorizationException $e) {
            self::assertSame($actor->name, $actor->fresh()->name);
            self::assertNotSame('Forged', $other->fresh()->name);
        }
        $this->expectException(ValidationException::class);
        app(GrantManager::class)->validate($actor, 'Escalated', 'tenant', ['delete_user']);
    }

    public function test_duplicate_batch_targets_fail_before_any_mutation(): void
    {
        tenancy()->initialize($this->phaseTenant('DuplicateBatch'));
        $actor = TestRecordSeeder::create(TenantUser::class, []);
        $this->actingAs($actor, 'tenant');
        $original = $actor->name;

        try {
            app(AuthorizedBatch::class)->run($actor, 'update', [$actor, $actor], function ($rows): void {
                $rows->each->update(['name' => 'Duplicate mutation']);
            });
            self::fail('Duplicate batch target was accepted.');
        } catch (LogicException $exception) {
            self::assertSame('Duplicate targets are not allowed in an authorized batch.', $exception->getMessage());
        }
        self::assertSame($original, $actor->fresh()->name);
    }

    public function test_central_geography_batches_authorize_every_target_on_the_shared_connection(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $actor = TestRecordSeeder::create(CentralUser::class);
        $this->actingAs($actor, 'web');
        $permission = ShieldResourcePermission::name(CountryResource::class, 'view');
        $actor->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        $first = TestRecordSeeder::create(Country::class);
        $second = TestRecordSeeder::create(Country::class);
        self::assertNotSame($actor->getConnection()->getName(), $first->getConnection()->getName());
        $identifiers = app(AuthorizedBatch::class)->run($actor, 'view', [$first, $second], fn ($records) => $records->modelKeys());
        self::assertSame([$first->getKey(), $second->getKey()], $identifiers);
        self::assertNotNull($first->fresh());
        self::assertNotNull($second->fresh());
        $protected = TestRecordSeeder::create(Country::class);
        $denied = TestRecordSeeder::create(CentralUser::class);
        $this->actingAs($denied, 'web');
        $called = false;

        try {
            app(AuthorizedBatch::class)->run($denied, 'view', [$protected], function () use (&$called): void {
                $called = true;
            });
            self::fail('A Central actor without the geography ability mutated reference data.');
        } catch (AuthorizationException) {
            self::assertFalse($called);
            self::assertNotNull($protected->fresh());
        }
    }

    public function test_tenant_batches_cannot_mutate_shared_geography(): void
    {
        $country = TestRecordSeeder::create(Country::class);
        tenancy()->initialize($this->phaseTenant('DeniedGeographyBatch'));
        $actor = TenantUser::whereHas('roles', fn ($query) => $query->where('name', 'Super Admin'))->firstOrFail();
        $this->actingAs($actor, 'tenant');
        $called = false;

        try {
            app(AuthorizedBatch::class)->run($actor, 'delete', [$country], function () use (&$called): void {
                $called = true;
            });
            self::fail('A tenant actor mutated shared Central geography.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
            self::assertFalse($called);
            self::assertNotNull($country->fresh());
        }
    }

    public function test_role_assignment_cannot_target_an_employee_outside_the_operators_scope(): void
    {
        tenancy()->initialize($this->phaseTenant('RoleScope'));
        $actor = TestRecordSeeder::create(TenantUser::class, []);
        $subject = TestRecordSeeder::create(TenantUser::class, []);
        $this->grant($actor, 'update_user', 'assign_roles_user');
        $this->actingAs($actor, 'tenant');
        $role = Role::create(['name' => 'Scoped role', 'guard_name' => 'tenant']);

        try {
            app(GrantManager::class)->assignRoles($actor, $subject, [$role->id]);
            self::fail('An out-of-scope role assignment was accepted.');
        } catch (AuthorizationException) {
            self::assertFalse($subject->fresh()->hasRole($role));
        }
    }

    public function test_role_creation_does_not_grant_the_ability_to_modify_existing_roles(): void
    {
        tenancy()->initialize($this->phaseTenant('RoleCreate'));
        $actor = TestRecordSeeder::create(TenantUser::class, []);
        $this->grant($actor, 'create_role', 'assign_roles_user', 'view_user');
        $this->actingAs($actor, 'tenant');
        $role = app(GrantManager::class)->createRole($actor, 'Reader', 'tenant', ['view_user']);
        self::assertTrue($role->hasPermissionTo('view_user'));
        $this->expectException(AuthorizationException::class);
        app(GrantManager::class)->syncPermissions($actor, $role, []);
    }

    private function grant(TenantUser $actor, string ...$permissions): void
    {
        foreach ($permissions as $name) {
            $actor->givePermissionTo(Permission::findOrCreate($name, 'tenant'));
        }
    }
}
