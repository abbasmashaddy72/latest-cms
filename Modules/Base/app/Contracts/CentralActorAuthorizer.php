<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

interface CentralActorAuthorizer
{
    public function allows(Authenticatable $actor, string $ability): bool;
}
