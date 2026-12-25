<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\DTOs\AccessDecision;
use Modules\Base\DTOs\ExecutionContext;

class UnavailableModuleAccess implements ModuleAccess
{
    public function decide(string $module, ExecutionContext $context): AccessDecision
    {
        return new AccessDecision($module, 'unavailable', 'runtime_adapter_missing');
    }
}
