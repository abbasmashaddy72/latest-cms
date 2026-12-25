<?php

declare(strict_types=1);

namespace Modules\IAM\Contracts;

interface ExternalGrantPolicy
{
    /** @return list<string> */
    public function permissions(string $guard): array;
}
