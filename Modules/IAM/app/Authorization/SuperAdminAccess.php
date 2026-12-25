<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\IAM\Models\BaseUser;

/** Require actual same-guard Super Admin role membership, not just a label. */
class SuperAdminAccess
{
    public function allows(?Authenticatable $actor, string $guard): bool
    {
        if (! $actor instanceof BaseUser || ! app(ActorBoundary::class)->allows($actor)) {
            return false;
        }

        $superAdminName = Utils::getSuperAdminName();

        return is_string($superAdminName) && $superAdminName !== ''
            && $actor->hasRole($superAdminName, $guard);
    }
}
