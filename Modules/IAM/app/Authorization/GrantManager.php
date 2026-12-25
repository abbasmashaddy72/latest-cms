<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\Base\Modules\ModuleRegistry;
use Modules\IAM\Models\BaseUser;
use Modules\IAM\Models\Permission;
use Modules\IAM\Models\Role;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Permissions\PermissionRegistry;
use Modules\Tenant\Services\ModuleManager;
use Spatie\Permission\PermissionRegistrar;

class GrantManager
{
    /** @param list<string> $permissions */
    public function validate(?Authenticatable $actor, string $roleName, string $guard, array $permissions): void
    {
        validator(compact('roleName', 'permissions'), [
            'roleName' => 'required|string|max:255',
            'permissions' => 'array|list|max:2000',
            'permissions.*' => 'required|string|distinct|max:255',
        ])->validate();
        abort_unless($actor instanceof BaseUser && app(ActorBoundary::class)->allows($actor) && app(ModuleManager::class)->isAvailable('iam'), 403);
        $actor->unsetRelation('roles')->unsetRelation('permissions');
        abort_unless($actor->can('assign_roles_user'), 403);
        $expected = tenancy()->initialized ? 'tenant' : 'web';

        if ($guard !== $expected || $roleName === Utils::getSuperAdminName() && ! app(SuperAdminAccess::class)->allows($actor, $guard)) {
            throw ValidationException::withMessages(['permissions' => 'The role or guard cannot be delegated by this actor.']);
        }
        $valid = $this->validPermissions();

        foreach ($permissions as $permission) {
            if (! in_array($permission, $valid, true) || ! $actor->can($permission)) {
                throw ValidationException::withMessages(['permissions' => 'Only available capabilities already held by the actor may be delegated.']);
            }
        }
    }

    /** @param list<int> $roleIds */
    public function validateRoles(?Authenticatable $actor, array $roleIds): void
    {
        validator(['roles' => $roleIds], ['roles' => 'array|list|max:100', 'roles.*' => 'required|integer|min:1|distinct'])->validate();
        $this->validate($actor, 'delegated', tenancy()->initialized ? 'tenant' : 'web', []);
        abort_unless($actor instanceof BaseUser && app(ActorBoundary::class)->allows($actor) && $actor->can('assign_roles_user'), 403);

        foreach (Role::query()
            ->whereIn('id', $roleIds)
            ->with('permissions')
            ->get() as $role) {
            $this->validate($actor, $role->name, $role->guard_name, $role->permissions->pluck('name')->all());
        }

        if (Role::query()->whereIn('id', $roleIds)->count() !== count(array_unique($roleIds))) {
            throw ValidationException::withMessages(['roles' => 'Unknown role assignment.']);
        }
    }

    public function validPermissions(): array
    {
        if (tenancy()->initialized) {
            // Module entitlement remains authoritative inside tenant DBs.
            // Discovery mode cannot make unentitled permissions assignable.
            return app(PermissionRegistry::class)->validFor(tenant());
        }

        $catalogue = app(ModulePermissionCatalogue::class);
        $valid = [
            ...$catalogue->baselineFor('central'),
            ...$catalogue->forPanels(['central', 'cms'], $catalogue->modules()),
        ];

        // Central Shield keys are discovered from actual Filament panels, not
        // guaranteed to be present in the older ModuleRegistry catalogue.
        // Only persisted keys may be delegated.
        $generated = Permission::query()
            ->where('guard_name', 'web')
            ->pluck('name')
            ->all();

        return array_values(array_unique(array_intersect($valid, $generated)));
    }

    public function assignRoles(?Authenticatable $actor, BaseUser $subject, array $roleIds): void
    {
        abort_unless(app(ActorBoundary::class)->allows($actor, $subject), 403);
        $subject->getConnection()->transaction(function () use ($actor, $subject, $roleIds): void {
            $subject = $subject->newQuery()
                ->whereKey($subject->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($actor)->authorize('update', $subject);
            $this->validateRoles($actor, $roleIds);

            if ($subject instanceof TenantUser) {
                $subject->assertAdministratorCanBeRemoved($roleIds);
            }

            $audit = app(SensitiveOperationAudit::class);
            $receipt = $audit->before('role.assignment', $subject, ['role_ids' => $roleIds]);
            $subject->syncRoles($roleIds);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $audit->completed('role.assignment', $subject, $receipt);
        });
    }

    public function syncPermissions(?Authenticatable $actor, Role $role, array $permissions): void
    {
        abort_unless(app(ActorBoundary::class)->allows($actor, $role), 403);
        $role->getConnection()->transaction(function () use ($actor, $role, $permissions): void {
            $role = $role->newQuery()
                ->whereKey($role->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(app(ActorBoundary::class)->allows($actor, $role), 403);
            Gate::forUser($actor)->authorize('update', $role);
            $this->persistPermissions($actor, $role, $permissions);
        });
    }

    /**
     * Edit only permissions visible in the current panel. Existing grants
     * belonging to other panels, including older custom keys, are retained.
     *
     * @param list<string> $selected
     * @param list<string> $editable
     */
    public function syncPanelPermissions(?Authenticatable $actor, Role $role, array $selected, array $editable): void
    {
        abort_unless(app(ActorBoundary::class)->allows($actor, $role), 403);
        $role->getConnection()->transaction(function () use ($actor, $role, $selected, $editable): void {
            $role = $role->newQuery()
                ->whereKey($role->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($actor)->authorize('update', $role);
            $editableSet = array_fill_keys($editable, true);

            foreach ($selected as $name) {
                if (! isset($editableSet[$name])) {
                    throw ValidationException::withMessages(['permissions' => 'A permission is outside the active Filament panel.']);
                }
            }
            $this->validate($actor, $role->name, $role->guard_name, $selected);

            $existing = $role->permissions()->get();
            $preserved = $existing->filter(
                static fn ($permission): bool => ! isset($editableSet[$permission->name]),
            );
            $chosen = Permission::query()
                ->where('guard_name', $role->guard_name)
                ->whereIn('name', $selected)
                ->get();

            if ($chosen->count() !== count($selected)) {
                throw ValidationException::withMessages(['permissions' => 'Some permissions have not been generated. Run permissions:generate first.']);
            }

            $audit = app(SensitiveOperationAudit::class);
            $receipt = $audit->before('permission.assignment', $role, [
                'capabilities' => $selected,
                'scope' => 'filament_panel',
            ]);
            $role->syncPermissions($preserved->concat($chosen));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $audit->completed('permission.assignment', $role, $receipt);
        });
    }

    public function createRole(?Authenticatable $actor, string $name, string $guard, array $permissions): Role
    {
        $this->validate($actor, $name, $guard, $permissions);
        Gate::forUser($actor)->authorize('create', Role::class);

        return (new Role)
            ->getConnection()
            ->transaction(function () use ($actor, $name, $guard, $permissions): Role {
                /** @var Role $role */
                $role = Role::create(['name' => $name, 'guard_name' => $guard]);
                $this->persistPermissions($actor, $role, $permissions);

                return $role;
            });
    }

    private function persistPermissions(?Authenticatable $actor, Role $role, array $permissions): void
    {
        $this->validate($actor, $role->name, $role->guard_name, $permissions);
        $valid = $this->validPermissions();
        $obsolete = $role->permissions()->whereNotIn('name', $valid)->get();
        $models = collect($permissions)
            ->map(fn (string $name) => Permission::findOrCreate($name, $role->guard_name))
            ->merge($obsolete);
        $audit = app(SensitiveOperationAudit::class);
        $receipt = $audit->before('permission.assignment', $role, ['capabilities' => $permissions]);
        $role->syncPermissions($models);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $audit->completed('permission.assignment', $role, $receipt);
    }
}
