<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface FeatureAccess
{
    public function enabled(string $module, string $feature): bool;

    public function allowsClass(string $module, string $class, string $kind): bool;

    public function disabledClass(string $class, string $kind): ?string;
}
