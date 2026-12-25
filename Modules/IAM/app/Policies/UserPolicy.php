<?php

declare(strict_types=1);

namespace Modules\IAM\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Authorization\UserVisibility;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\IAM\Models\BaseUser;
use Modules\Base\Contracts\ModuleAccess;

class UserPolicy extends AbstractShieldResourcePolicy
{
    protected const RESOURCE = UserResource::class;

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->capability($actor, 'view_any');
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->capability($actor, 'create');
    }

    public function deleteAny(Authenticatable $actor): bool
    {
        return $this->capability($actor, 'delete_any');
    }

    public function restoreAny(Authenticatable $actor): bool
    {
        return $this->capability($actor, 'restore_any');
    }

    public function forceDeleteAny(Authenticatable $actor): bool
    {
        return $this->capability($actor, 'force_delete_any');
    }

    public function reorder(Authenticatable $actor): bool
    {
        return $this->capability($actor, 'reorder');
    }

    public function view(Authenticatable $actor, BaseUser $record): bool
    {
        return $this->record($actor, $record, 'view');
    }

    public function update(Authenticatable $actor, BaseUser $record): bool
    {
        return $this->record($actor, $record, 'update');
    }

    public function delete(Authenticatable $actor, BaseUser $record): bool
    {
        return $this->record($actor, $record, 'delete');
    }

    public function restore(Authenticatable $actor, BaseUser $record): bool
    {
        return $this->record($actor, $record, 'restore');
    }

    public function forceDelete(Authenticatable $actor, BaseUser $record): bool
    {
        return $this->record($actor, $record, 'force_delete');
    }

    public function replicate(Authenticatable $actor, BaseUser $record): bool
    {
        return $this->record($actor, $record, 'replicate');
    }

    private function capability(Authenticatable $actor, string $ability): bool
    {
        if (! $actor instanceof BaseUser || ! app(ActorBoundary::class)->allows($actor) || ! app(ModuleAccess::class)->decide('iam')->allowed()) {
            return false;
        }

        return $this->permits($actor, $ability);
    }

    private function record(Authenticatable $actor, BaseUser $record, string $ability): bool
    {
        return $this->capability($actor, $ability) && app(UserVisibility::class)->allows($actor, $record) && ($ability === 'view' || ! $record->hasRole(config('filament-shield.super_admin.name')) || $actor->can('assign_super_admin'));
    }
}
