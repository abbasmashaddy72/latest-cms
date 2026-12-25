<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Modules\Base\Contracts\FeatureAccess;

class AllowEnabledFeatureAccess implements FeatureAccess
{
    public function enabled(string $module, string $feature): bool
    {
        return true;
    }

    public function allowsClass(string $module, string $class, string $kind): bool
    {
        return true;
    }

    public function disabledClass(string $class, string $kind): ?string
    {
        return null;
    }
}
