<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Identical central-only conditions formerly repeated in the plan/module policies. */
trait CentralShieldCrudAbilities
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->centralPermits($user, 'view_any');
    }

    public function view(Authenticatable $user, Model $record): bool
    {
        return $this->centralPermits($user, 'view');
    }

    public function create(Authenticatable $user): bool
    {
        return $this->centralPermits($user, 'create');
    }

    public function update(Authenticatable $user, Model $record): bool
    {
        return $this->centralPermits($user, 'update');
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        return $this->centralPermits($user, 'delete');
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return $this->centralPermits($user, 'delete_any');
    }

    public function forceDelete(Authenticatable $user, Model $record): bool
    {
        if (! $this->supportsSoftDeletes($record)) {
            return false;
        }

        return $this->centralPermits($user, 'force_delete');
    }

    public function forceDeleteAny(Authenticatable $user): bool
    {
        $resource = static::RESOURCE;

        if ($resource === '' || ! method_exists($resource, 'getModel')
            || ! $this->supportsSoftDeletes($resource::getModel())) {
            return false;
        }

        return $this->centralPermits($user, 'force_delete_any');
    }

    public function restore(Authenticatable $user, Model $record): bool
    {
        if (! $this->supportsSoftDeletes($record)) {
            return false;
        }

        return $this->centralPermits($user, 'restore');
    }

    public function restoreAny(Authenticatable $user): bool
    {
        $resource = static::RESOURCE;

        if ($resource === '' || ! method_exists($resource, 'getModel')
            || ! $this->supportsSoftDeletes($resource::getModel())) {
            return false;
        }

        return $this->centralPermits($user, 'restore_any');
    }

    public function replicate(Authenticatable $user, Model $record): bool
    {
        return $this->centralPermits($user, 'replicate');
    }

    public function reorder(Authenticatable $user): bool
    {
        return $this->centralPermits($user, 'reorder');
    }

    protected function centralPermits(Authenticatable $user, string $ability): bool
    {
        return ! tenancy()->initialized
            && is_a($user, config('auth.providers.users.model'))
            && $this->permits($user, $ability);
    }

    /** Deny restore and permanent deletion if the model has no Eloquent SoftDeletes lifecycle. */
    private function supportsSoftDeletes(Model|string $model): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($model), true);
    }
}
