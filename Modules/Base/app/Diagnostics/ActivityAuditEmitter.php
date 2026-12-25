<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\DTOs\AuditRecord;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;

readonly class ActivityAuditEmitter implements AuditEmitter
{
    public function __construct(private SettingsContextResolver $contexts, private Redactor $redactor) {}

    public function emit(AuditRecord $record): void
    {
        $context = $this->contexts->resolve(SettingsScope::Both);

        if ($context->scope !== $record->context->scope() || $context->tenantId !== $record->context->tenantId) {
            throw new LogicException('Audit context does not match the active persistence context.');
        }
        // Capture the connection and redacted snapshot now; a worker may switch context after commit.
        $connection = DB::connection($context->connection);
        $properties = json_encode($this->redactor->redact([
            ...$record->context->toArray(),
            'module' => $record->module,
            'subject' => [
                'type' => $record->subjectType,
                'id' => $record->subjectId,
            ],
            'changes' => $record->changes,
        ]), JSON_THROW_ON_ERROR);
        $table = 'activity_log';
        $connection->afterCommit(static function () use ($connection, $record, $properties, $table): void {
            try {
                $connection->table($table)
                    ->insert([
                        'log_name' => 'mandatory_audit',
                        'description' => $record->operation,
                        'event' => $record->operation,
                        'idempotency_key' => $record->identity(),
                        'properties' => $properties,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
            } catch (UniqueConstraintViolationException $exception) {
                if (! $connection->table($table)->where('idempotency_key', $record->identity())->exists()) {
                    throw $exception;
                }
            }
        });
    }
}
