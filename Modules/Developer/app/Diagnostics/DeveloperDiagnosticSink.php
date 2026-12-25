<?php

declare(strict_types=1);

namespace Modules\Developer\Diagnostics;

use Modules\Base\Contracts\DiagnosticSink;
use Modules\Base\Diagnostics\LogDiagnosticSink;
use Modules\Base\DTOs\ExecutionContext;

readonly class DeveloperDiagnosticSink implements DiagnosticSink
{
    public function __construct(private LogDiagnosticSink $log, private IncidentRecorder $incidents) {}

    public function write(string $severity, array $record, ?ExecutionContext $context = null): void
    {
        try {
            // The recorder/policy already enforces enabled + level for optional events.
            $this->log->write($severity, $record);
        } finally {
            // Database storage is for actionable incidents, not high-volume debug traffic.
            if (config('diagnostics.database_logging.enabled', true) === true
                && in_array($severity, ['warning', 'error', 'critical', 'alert', 'emergency'], true)) {
                $this->incidents->record($severity, $record, $context);
            }
        }
    }
}
