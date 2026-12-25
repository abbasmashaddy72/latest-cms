<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Common Shield naming and permission-checking behavior for resource policies.
 *
 * Deliberately does not define public model CRUD methods: resource policies may
 * use model-specific parameters, which would violate PHP variance against a
 * parent method taking Model. Opt in to ShieldCrudAbilities for standard CRUD.
 * Domain-specific policies keep their own record/tenant checks.
 *
 * DO NOT add view(Model), update(Model), delete(Model), etc. here: PHP
 * method parameter variance would break policies accepting concrete models.
 * Opt-in traits supply defaults without changing the inheritance contract.
 */
abstract class AbstractShieldResourcePolicy
{
    use HandlesAuthorization;

    protected const RESOURCE = '';

    protected function permissionName(string $ability): string
    {
        if (static::RESOURCE === '') {
            return '';
        }

        return ShieldResourcePermission::name(static::RESOURCE, $ability);
    }

    protected function permits(Authenticatable $user, string $ability): bool
    {
        $permission = $this->permissionName($ability);

        return $permission !== '' && $user->can($permission);
    }

    /** Laravel policy abilities -> Shield prefix, without hardcoded resource identifier. */
    protected function permissionForAbility(string $ability): string
    {
        $prefix = match ($ability) {
            'viewAny' => 'view_any',
            'view' => 'view',
            'create' => 'create',
            'update' => 'update',
            'delete' => 'delete',
            'deleteAny' => 'delete_any',
            'forceDelete' => 'force_delete',
            'forceDeleteAny' => 'force_delete_any',
            'restore' => 'restore',
            'restoreAny' => 'restore_any',
            'replicate' => 'replicate',
            'reorder' => 'reorder',
            default => '',
        };

        return $prefix === '' ? '' : $this->permissionName($prefix);
    }

    /** Shared central/tenant model: use the actual resource registered in context. */
    protected function permitsForContext(
        Authenticatable $user,
        string $centralResource,
        string $tenantResource,
        string $ability,
    ): bool {
        return ShieldResourcePermission::allowsForContext($user, $centralResource, $tenantResource, $ability);
    }
}
