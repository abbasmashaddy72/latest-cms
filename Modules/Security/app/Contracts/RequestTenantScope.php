<?php

declare(strict_types=1);

namespace Modules\Security\Contracts;

interface RequestTenantScope
{
    public function resolve(string $host): ?string;
}
