<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Modules\Base\DTOs\ExecutionContext;

interface ContextProvider
{
    public function current(): ExecutionContext;
}
