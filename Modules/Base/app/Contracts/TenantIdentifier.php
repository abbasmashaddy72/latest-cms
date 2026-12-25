<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface TenantIdentifier
{
    /** Read the current tenant identity without resolving an authentication guard. */
    public function id(): ?string;
}
