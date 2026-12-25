<?php

declare(strict_types=1);

namespace Modules\IAM\DTOs;

readonly class AuthorizationDecision
{
    public function __construct(public bool $allowed, public string $capability, public ?string $permission, public ?string $policy, public string $relationship, public ?string $tenantId, public bool $available, public string $reason, public ?int $departmentId = null) {}

    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
