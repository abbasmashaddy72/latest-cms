<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\DTOs\ExecutionContext;

class DenyActorAuthorizer implements ActorAuthorizer
{
    public function allows(string $ability, ExecutionContext $context): bool
    {
        return false;
    }
}
