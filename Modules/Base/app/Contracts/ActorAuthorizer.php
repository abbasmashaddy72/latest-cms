<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Modules\Base\DTOs\ExecutionContext;

interface ActorAuthorizer
{
    public function allows(string $ability, ExecutionContext $context): bool;
}
