<?php

declare(strict_types=1);

namespace Modules\Base\DTOs;

use InvalidArgumentException;
use Modules\Base\Modules\ModuleDefinition;

readonly class AuditRecord
{
    public function __construct(public string $module, public string $operation, public ExecutionContext $context, public string $idempotencyKey, public array $changes = [], public ?string $subjectType = null, public ?string $subjectId = null)
    {
        ModuleDefinition::assertKey($module);

        if (! preg_match('/^[a-z][a-z0-9_.-]*$/D', $operation) || $idempotencyKey === '' || strlen($idempotencyKey) > 191 || ($subjectType === null) !== ($subjectId === null)) {
            throw new InvalidArgumentException('Audit records require an operation, bounded idempotency key and paired subject identity.');
        }
    }

    public function identity(): string
    {
        return hash('sha256', implode("\x00", [
            $this->context->scope(),
            $this->context->tenantId ?? '',
            $this->module,
            $this->operation,
            $this->idempotencyKey,
        ]));
    }
}
