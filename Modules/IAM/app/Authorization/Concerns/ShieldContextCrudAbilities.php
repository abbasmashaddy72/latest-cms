<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/** Standard Shield abilities for policies sharing central and tenant resources. */
trait ShieldContextCrudAbilities
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->contextPermits($user, 'view_any');
    }

    public function view(Authenticatable $user, Model $record): bool
    {
        return $this->contextPermits($user, 'view');
    }

    public function create(Authenticatable $user): bool
    {
        return $this->contextPermits($user, 'create');
    }

    public function update(Authenticatable $user, Model $record): bool
    {
        return $this->contextPermits($user, 'update');
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        return $this->contextPermits($user, 'delete');
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return $this->contextPermits($user, 'delete_any');
    }

    public function forceDelete(Authenticatable $user, Model $record): bool
    {
        return $this->contextPermits($user, 'force_delete');
    }

    public function forceDeleteAny(Authenticatable $user): bool
    {
        return $this->contextPermits($user, 'force_delete_any');
    }

    public function restore(Authenticatable $user, Model $record): bool
    {
        return $this->contextPermits($user, 'restore');
    }

    public function restoreAny(Authenticatable $user): bool
    {
        return $this->contextPermits($user, 'restore_any');
    }

    public function replicate(Authenticatable $user, Model $record): bool
    {
        return $this->contextPermits($user, 'replicate');
    }

    public function reorder(Authenticatable $user): bool
    {
        return $this->contextPermits($user, 'reorder');
    }

    protected function contextPermits(Authenticatable $user, string $ability): bool
    {
        return static::CENTRAL_RESOURCE !== ''
            && static::TENANT_RESOURCE !== ''
            && $this->permitsForContext($user, static::CENTRAL_RESOURCE, static::TENANT_RESOURCE, $ability);
    }
}
