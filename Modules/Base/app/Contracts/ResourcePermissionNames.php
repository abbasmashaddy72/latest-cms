<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface ResourcePermissionNames
{
    public function identifier(string $resource): string;

    public function permission(string $resource, string $prefix): string;
}
