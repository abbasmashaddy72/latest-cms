<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Contracts\PrivateMediaAccess;
use Modules\IAM\Authorization\ActorBoundary;

class OwnedPrivateMediaAccess implements PrivateMediaAccess
{
    public function allows(Authenticatable $actor, Model $record): bool
    {
        if (! app(ActorBoundary::class)->allows($actor, $record)) {
            return false;
        }

        if (preg_match('/^Modules\\\\([^\\\\]+)\\\\/', $record::class, $owner) && ! app(ModuleAccess::class)->decide(strtolower($owner[1]))->allowed()) {
            return false;
        }

        return Gate::forUser($actor)->allows('view', $record);
    }
}
