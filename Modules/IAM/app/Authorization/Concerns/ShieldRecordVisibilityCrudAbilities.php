<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\HRM\Security\RecordVisibility;

/** Preserves HRM module/actor capability checks and record visibility. */
trait ShieldRecordVisibilityCrudAbilities
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->visibleCapability($user, 'view_any');
    }

    public function view(Authenticatable $user, Model $record): bool
    {
        return $this->visibleCapability($user, 'view', $record);
    }

    public function create(Authenticatable $user): bool
    {
        return $this->visibleCapability($user, 'create');
    }

    public function update(Authenticatable $user, Model $record): bool
    {
        return $this->visibleCapability($user, 'update', $record);
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        return $this->visibleCapability($user, 'delete', $record);
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return $this->visibleCapability($user, 'delete_any');
    }

    public function forceDelete(Authenticatable $user, Model $record): bool
    {
        return $this->visibleCapability($user, 'force_delete', $record);
    }

    public function forceDeleteAny(Authenticatable $user): bool
    {
        return $this->visibleCapability($user, 'force_delete_any');
    }

    public function restore(Authenticatable $user, Model $record): bool
    {
        return $this->visibleCapability($user, 'restore', $record);
    }

    public function restoreAny(Authenticatable $user): bool
    {
        return $this->visibleCapability($user, 'restore_any');
    }

    public function replicate(Authenticatable $user, Model $record): bool
    {
        return $this->visibleCapability($user, 'replicate', $record);
    }

    public function reorder(Authenticatable $user): bool
    {
        return $this->visibleCapability($user, 'reorder');
    }

    protected function visibleCapability(Authenticatable $user, string $ability, ?Model $record = null): bool
    {
        return app(RecordVisibility::class)->hasCapability($user, $this->permissionName($ability)) && ($record === null || app(RecordVisibility::class)->allows($user, $record));
    }
}
