<?php

declare(strict_types=1);

namespace Modules\IAM\DTOs;

readonly class HierarchySnapshot
{
    /**
     * @param array<int, array{user: int, department: int, manager: ?int, branch: ?int}> $memberships
     * @param array<int, ?int> $departments
     */
    public function __construct(public string $tenantId, public array $memberships, public array $departments) {}
}
