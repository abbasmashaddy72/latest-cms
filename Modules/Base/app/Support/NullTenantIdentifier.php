<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Modules\Base\Contracts\TenantIdentifier;

class NullTenantIdentifier implements TenantIdentifier
{
    public function id(): ?string
    {
        return null;
    }
}
