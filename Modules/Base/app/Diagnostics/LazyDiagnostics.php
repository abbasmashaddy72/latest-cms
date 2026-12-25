<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use Closure;
use Modules\Base\Contracts\DiagnosticRecorder;
use Modules\Base\Contracts\DiagnosticSink;
use Modules\Base\DTOs\ExecutionContext;
use Throwable;

final class LazyDiagnostics implements DiagnosticRecorder
{
    private bool $recording = false;

    private int $events = 0;

    public function __construct(private readonly DiagnosticPolicy $policy, private readonly DiagnosticSink $sink, private readonly Redactor $redactor, private readonly int|Closure $maxEvents = 100) {}

    public function record(string $module, string $category, string $operation, ExecutionContext $context, Closure $payload, string $severity = 'debug'): bool
    {
        if ($this->recording || ! $this->policy->enabled($module, $category, $operation) || ! $this->policy->accepts($module, $category, $severity, $operation)
            || $this->events >= $this->limit()) {
            return false;
        }
        $this->recording = true;

        try {
            $this->events++;
            $details = $payload();
            $this->sink->write($severity, $this->redactor->diagnostic([
                ...$context->toArray(),
                'module' => $module,
                'category' => $category,
                'feature' => $category,
                'event' => $operation,
                'optional' => true,
                'operation' => $operation,
                'duration_ms' => $details['duration_ms'] ?? null,
                'outcome' => $details['result'] ?? 'observed',
                'panel' => $details['panel'] ?? $context->panel,
                'details' => $details,
            ]));

            return true;
        } catch (Throwable) {
            // Optional diagnostics cannot change business outcomes or recursively log failures.
            return false;
        } finally {
            $this->recording = false;
        }
    }

    public function exhausted(): bool
    {
        return $this->recording || $this->events >= $this->limit();
    }

    public function reset(): void
    {
        $this->events = 0;
    }

    public function error(string $module, string $operation, ExecutionContext $context, array $safeDetails = []): void
    {
        if ($this->recording) {
            error_log('Required module error occurred while recording diagnostics.');

            return;
        }
        $this->recording = true;

        try {
            $this->sink->write('error', $this->redactor->diagnostic([
                ...$context->toArray(),
                'module' => $module,
                'category' => 'exceptions',
                'feature' => 'exceptions',
                'event' => $operation,
                'operation' => $operation,
                'result' => 'failed',
                'outcome' => 'failed',
                'details' => $safeDetails,
            ]));
        } catch (Throwable) {
            error_log('Required module error: diagnostic sink unavailable.');
        } finally {
            $this->recording = false;
        }
    }

    private function limit(): int
    {
        return max(0, $this->maxEvents instanceof Closure ? ($this->maxEvents)() : $this->maxEvents);
    }
}
