<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Modules\Base\DTOs\AccessDecision;
use Modules\Base\DTOs\ExecutionContext;

interface ModuleAccess
{
    public function decide(string $module, ExecutionContext $context): AccessDecision;
}
