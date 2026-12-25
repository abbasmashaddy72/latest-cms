<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Models\CentralUser;
use Modules\Tenant\Services\ModuleManager;

class DeveloperAccess
{
    public function allows(string $permission = 'view_developer', ?Authenticatable $actor = null): bool
    {
        $actor ??= auth('web')->user();

        return ! tenancy()->initialized && $actor instanceof CentralUser && app(ActorBoundary::class)->allows($actor) && app(ModuleManager::class)->isAvailable('developer') && $actor->can($permission);
    }

    public function authorize(string $permission = 'view_developer'): CentralUser
    {
        abort_unless($this->allows($permission), 403);

        return auth('web')->user();
    }
}
