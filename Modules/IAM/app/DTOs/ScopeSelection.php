<?php

declare(strict_types=1);

namespace Modules\IAM\DTOs;

readonly class ScopeSelection
{
    /** @param list<int> $users @param list<int> $departments */
    public function __construct(public array $users = [], public array $departments = [], public string $reason = 'missing_hierarchy') {}
}
