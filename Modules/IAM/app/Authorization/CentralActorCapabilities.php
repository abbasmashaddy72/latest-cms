<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Base\Contracts\CentralActorAuthorizer;
use Modules\IAM\Models\CentralUser;

class CentralActorCapabilities implements CentralActorAuthorizer
{
    public function allows(Authenticatable $actor, string $ability): bool
    {
        if (! $actor instanceof CentralUser) {
            return false;
        }
        $fresh = $actor->newQuery()
            ->whereKey($actor->getKey())
            ->where('is_active', true)
            ->first();

        if (! $fresh || $fresh->authorizationTenantId() !== null || $ability === '' || strlen($ability) > 191) {
            return false;
        }
        // Explicit central SQL avoids the tenant-bound permission cache during reviewed cross-context administration.
        $connection = $fresh->getConnection();
        $tables = config('permission.table_names');
        $types = [CentralUser::class, $fresh->getMorphClass()];
        $direct = $connection->table($tables['model_has_permissions'] . ' as grants')
            ->join($tables['permissions'] . ' as permissions', 'permissions.id', '=', 'grants.permission_id')
            ->whereIn('grants.model_type', $types)
            ->where('grants.model_id', $fresh->getKey())
            ->where('permissions.guard_name', 'web')
            ->where('permissions.name', $ability)
            ->exists();

        if ($direct) {
            return true;
        }

        return $connection->table($tables['model_has_roles'] . ' as memberships')
            ->join($tables['roles'] . ' as roles', 'roles.id', '=', 'memberships.role_id')
            ->join($tables['role_has_permissions'] . ' as grants', 'grants.role_id', '=', 'roles.id')
            ->join($tables['permissions'] . ' as permissions', 'permissions.id', '=', 'grants.permission_id')
            ->whereIn('memberships.model_type', $types)
            ->where('memberships.model_id', $fresh->getKey())
            ->where('roles.guard_name', 'web')
            ->where('permissions.guard_name', 'web')
            ->where('permissions.name', $ability)
            ->exists();
    }
}
