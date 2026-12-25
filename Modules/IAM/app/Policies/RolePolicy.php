<?php

declare(strict_types=1);

namespace Modules\IAM\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Authorization\ShieldResourcePermission;
use Modules\IAM\Authorization\SuperAdminAccess;
use Modules\IAM\Filament\Resources\RoleResource;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\Tenant\Services\ModuleManager;
use Spatie\Permission\Models\Role;

class RolePolicy extends AbstractShieldResourcePolicy
{
    protected const RESOURCE = RoleResource::class;

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->capability($actor, $this->permissionName('view_any'));
    }

    public function view(Authenticatable $actor, Role $role): bool
    {
        return $this->viewAny($actor) && app(ActorBoundary::class)->allows($actor, $role) && $this->permits($actor, 'view') && $role->guard_name === (tenancy()->initialized ? 'tenant' : 'web');
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->capability($actor, $this->permissionName('create')) && $actor->can(ShieldResourcePermission::name(UserResource::class, 'assign_roles'));
    }

    public function update(Authenticatable $actor, Role $role): bool
    {
        return $this->capability($actor, $this->permissionName('update')) && app(ActorBoundary::class)->allows($actor, $role) && $role->guard_name === (tenancy()->initialized ? 'tenant' : 'web') && $actor->can(ShieldResourcePermission::name(UserResource::class, 'assign_roles')) && ($role->name !== config('filament-shield.super_admin.name') || app(SuperAdminAccess::class)->allows($actor, $role->guard_name));
    }

    public function delete(Authenticatable $actor, Role $role): bool
    {
        return ! ($role->guard_name === 'tenant' && $role->name === config('filament-shield.super_admin.name'))
            && $this->update($actor, $role) && $this->permits($actor, 'delete');
    }

    public function deleteAny(Authenticatable $actor): bool
    {
        return $this->capability($actor, $this->permissionName('delete_any')) && $actor->can(ShieldResourcePermission::name(UserResource::class, 'assign_roles'));
    }

    private function capability(Authenticatable $actor, string $permission): bool
    {
        if (! app(ActorBoundary::class)->allows($actor) || ! app(ModuleManager::class)->isAvailable('iam')) {
            return false;
        }

        return $permission !== '' && $actor->can($permission);
    }
}
