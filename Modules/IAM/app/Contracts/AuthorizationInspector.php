<?php

declare(strict_types=1);

namespace Modules\IAM\Contracts;

use Illuminate\Database\Eloquent\Model;

interface AuthorizationInspector
{
    public function canInspect(): bool;

    public function explain(Model $record, string $ability): array;

    /** Registered models only; arbitrary class names are never resolved from input. */
    public function resources(): array;

    public function inspect(string $resource, string|int $recordId, string $ability, string|int $actorId): array;
}
