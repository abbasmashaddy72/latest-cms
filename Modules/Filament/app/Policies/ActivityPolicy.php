<?php

declare(strict_types=1);

namespace Modules\Filament\Policies;

use Modules\Base\Authorization\ChecksPolicyPermissions;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Rmsramos\Activitylog\Resources\Activitylog\ActivitylogResource;
use Spatie\Activitylog\Models\Activity;

class ActivityPolicy extends AbstractShieldResourcePolicy
{
    use ChecksPolicyPermissions;

    protected const RESOURCE = ActivitylogResource::class;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny($user): bool
    {
        return $this->hasPermission($user, $this->permissionName('view_any'));
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view($user, Activity $activity): bool
    {
        return $this->hasPermission($user, $this->permissionName('view'));
    }

    /**
     * Determine whether the user can create models.
     */
    public function create($user): bool
    {
        return $this->hasPermission($user, $this->permissionName('create'));
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update($user, Activity $activity): bool
    {
        return $activity->getAttribute('idempotency_key') === null && $this->hasPermission($user, $this->permissionName('update'));
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete($user, Activity $activity): bool
    {
        return $activity->getAttribute('idempotency_key') === null && $this->hasPermission($user, $this->permissionName('delete'));
    }

    /**
     * Determine whether the user can bulk delete models.
     */
    public function deleteAny($user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete($user, Activity $activity): bool
    {
        return $activity->getAttribute('idempotency_key') === null && $this->hasPermission($user, $this->permissionName('force_delete'));
    }

    /**
     * Determine whether the user can permanently bulk delete models.
     */
    public function forceDeleteAny($user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore($user, Activity $activity): bool
    {
        return $this->hasPermission($user, $this->permissionName('restore'));
    }

    /**
     * Determine whether the user can bulk restore models.
     */
    public function restoreAny($user): bool
    {
        return $this->hasPermission($user, $this->permissionName('restore_any'));
    }

    /**
     * Determine whether the user can replicate the model.
     */
    public function replicate($user, Activity $activity): bool
    {
        return $this->hasPermission($user, $this->permissionName('replicate'));
    }

    /**
     * Determine whether the user can reorder models.
     */
    public function reorder($user): bool
    {
        return $this->hasPermission($user, $this->permissionName('reorder'));
    }

    /*
     * Check if the user has the required permission.
     *
     * @param Authenticatable $user
     */
}
