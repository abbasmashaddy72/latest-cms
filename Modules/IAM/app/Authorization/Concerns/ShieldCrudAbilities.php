<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Default Shield CRUD abilities for policies without additional domain restrictions. */
trait ShieldCrudAbilities
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->permits($user, 'view_any');
    }

    public function view(Authenticatable $user, Model $record): bool
    {
        return $this->permits($user, 'view');
    }

    public function create(Authenticatable $user): bool
    {
        return $this->permits($user, 'create');
    }

    public function update(Authenticatable $user, Model $record): bool
    {
        return $this->permits($user, 'update');
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        return $this->permits($user, 'delete');
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return $this->permits($user, 'delete_any');
    }

    public function restore(Authenticatable $user, Model $record): bool
    {
        if (! $this->supportsSoftDeletes($record)) {
            return false;
        }

        return $this->permits($user, 'restore');
    }

    public function restoreAny(Authenticatable $user): bool
    {
        $resource = static::RESOURCE;

        if ($resource === '' || ! method_exists($resource, 'getModel')
            || ! $this->supportsSoftDeletes($resource::getModel())) {
            return false;
        }

        return $this->permits($user, 'restore_any');
    }

    public function forceDelete(Authenticatable $user, Model $record): bool
    {
        if (! $this->supportsSoftDeletes($record)) {
            return false;
        }

        return $this->permits($user, 'force_delete');
    }

    public function forceDeleteAny(Authenticatable $user): bool
    {
        $resource = static::RESOURCE;

        if ($resource === '' || ! method_exists($resource, 'getModel')
            || ! $this->supportsSoftDeletes($resource::getModel())) {
            return false;
        }

        return $this->permits($user, 'force_delete_any');
    }

    public function replicate(Authenticatable $user, Model $record): bool
    {
        return $this->permits($user, 'replicate');
    }

    public function reorder(Authenticatable $user): bool
    {
        return $this->permits($user, 'reorder');
    }

    /** Deny restore and permanent deletion if the model has no Eloquent SoftDeletes lifecycle. */
    private function supportsSoftDeletes(Model|string $model): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($model), true);
    }
}
