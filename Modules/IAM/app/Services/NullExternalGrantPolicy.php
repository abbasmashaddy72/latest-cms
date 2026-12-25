<?php

declare(strict_types=1);

namespace Modules\IAM\Services;

use Modules\IAM\Contracts\ExternalGrantPolicy;

class NullExternalGrantPolicy implements ExternalGrantPolicy
{
    public function permissions(string $guard): array
    {
        return [];
    }
}
