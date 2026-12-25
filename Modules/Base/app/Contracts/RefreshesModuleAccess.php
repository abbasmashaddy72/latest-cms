<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface RefreshesModuleAccess
{
    public function refreshCurrentContext(): void;
}
