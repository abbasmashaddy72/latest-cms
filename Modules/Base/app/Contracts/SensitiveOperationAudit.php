<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Illuminate\Database\Eloquent\Model;

interface SensitiveOperationAudit
{
    public function before(string $operation, Model $subject, array $changes = []): string;

    public function completed(string $operation, Model $subject, string $receipt): void;
}
