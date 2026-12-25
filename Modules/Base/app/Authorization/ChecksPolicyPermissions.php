<?php

declare(strict_types=1);

namespace Modules\Base\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;

trait ChecksPolicyPermissions
{
    protected function hasPermission(mixed $user, string $permission): bool
    {
        return $user instanceof Authenticatable && $user->can($permission);
    }
}
