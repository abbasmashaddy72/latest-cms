<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Contracts\PrivateMediaAccess;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Models\TenantUser;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\SubAgent;
use Modules\InCore\Services\InsuranceAuthorization;
use Modules\Tenant\Services\ModuleManager;

class OwnedPrivateMediaAccess implements PrivateMediaAccess
{
    public function allows(Authenticatable $actor, Model $record): bool
    {
        if (! tenancy()->initialized || ! tenant()?->is_active) {
            return false;
        }
        $boundary = $actor instanceof TenantUser ? app(ActorBoundary::class)->allows($actor, $record) : (($actor instanceof Customer || $actor instanceof SubAgent) && app(InsuranceAuthorization::class)->actorAllowed($actor, $record));

        if (! $boundary) {
            return false;
        }

        if (preg_match('/^Modules\\\\([^\\\\]+)\\\\/', $record::class, $owner) && ! app(ModuleManager::class)->isAvailable(strtolower($owner[1]))) {
            return false;
        }

        return Gate::forUser($actor)->allows('view', $record);
    }
}
