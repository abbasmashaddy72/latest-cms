<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Modules\Base\Contracts\DiagnosticRecorder;
use Modules\Base\Providers\Internal\DiagnosticsServiceProvider;
use WeakMap;

/** Metadata-only framework hooks, attributed to the emitting namespace. */
final class LifecycleDiagnostics
{
    private ?WeakMap $models = null;

    private array $services = [];

    private bool $observing = false;

    public function model(string $name, array $data): void
    {
        $model = $data[0] ?? null;

        if (! $model instanceof Model || $this->observing || Diagnostics::muted()) {
            return;
        }
        [$event] = explode(':', substr($name, strlen('eloquent.')), 2);
        $module = Diagnostics::moduleFor($model::class);

        if (in_array($model::class, (array) config('diagnostics.modules.' . $module . '.excluded_models', []), true)) {
            return;
        }
        $pairs = [
            'creating' => 'created',
            'updating' => 'updated',
            'deleting' => 'deleted',
            'restoring' => 'restored',
            'forceDeleting' => 'forceDeleted',
            'saving' => 'saved',
        ];
        $started = null;
        $this->models ??= new WeakMap;

        if (isset($pairs[$event]) && Diagnostics::enabled($module, 'models', 'debug', $pairs[$event])) {
            $entry = $this->models[$model] ?? [];
            $entry[$pairs[$event]] = hrtime(true);
            $this->models[$model] = $entry;
        } elseif (isset($this->models[$model][$event])) {
            $entry = $this->models[$model];
            $started = $entry[$event];
            unset($entry[$event]);
            $this->models[$model] = $entry;
        }

        if (! Diagnostics::enabled($module, 'models', 'debug', $event)) {
            return;
        }
        $this->observing = true;

        try {
            Diagnostics::record($module, 'models', 'model.' . $event, fn (): array => [
                'class' => $model::class,
                // Created/updated means persisted, not committed when a transaction is open.
                'result' => match (true) {
                    isset($pairs[$event]) => 'attempted',
                    in_array($event, ['retrieved', 'replicating'], true) => 'observed',
                    $model->getConnection()->transactionLevel() > 0 => 'pending_commit',
                    default => 'persisted',
                },
                'duration_ms' => $started === null ? null : round((hrtime(true) - $started) / 1000000, 2),
            ]);
        } finally {
            $this->observing = false;
        }
    }

    public function query(QueryExecuted $query): void
    {
        if ($this->observing || Diagnostics::muted()
            || app()->resolved(DiagnosticRecorder::class) && app(DiagnosticRecorder::class) instanceof LazyDiagnostics && app(DiagnosticRecorder::class)->exhausted()) {
            return;
        }
        $event = $query->time >= max(0, (int) config('diagnostics.thresholds.slow_query_ms', 1000)) ? 'slow' : 'executed';
        $severity = $event === 'slow' ? 'notice' : 'debug';
        $policy = app(DiagnosticPolicy::class);

        if (! $policy->any('database', $event, $severity) && ! $policy->any('services', 'called')) {
            return;
        }
        $this->observing = true;

        try {
            $module = Diagnostics::currentModule();
            $service = null;

            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 32) as $frame) {
                $class = $frame['class'] ?? '';

                if (! str_starts_with($class, 'Modules\\') || str_contains($class, '\\Diagnostics\\')
                    || $class === DiagnosticsServiceProvider::class) {
                    continue;
                }
                $module = Diagnostics::moduleFor($class);

                if (str_contains($class, '\\Services\\')) {
                    $service = ['class' => $class, 'function' => $frame['function'] ?? 'unknown'];
                }

                break;
            }
            Diagnostics::record($module, 'database', 'query.' . $event, fn (): array => [
                'connection' => $query->connectionName,
                'duration_ms' => (float) $query->time,
                'query_hash' => hash_hmac('sha256', $query->sql, (string) config('app.key')),
                'result' => 'executed',
            ], $severity);

            // One technical invocation marker per service method, not one per row/query.
            if ($service !== null && count($this->services) < (int) config('diagnostics.max_events', 250)) {
                $key = $service['class'] . '::' . $service['function'];

                if (! isset($this->services[$key]) && Diagnostics::enabled($module, 'services', 'debug', 'called')) {
                    $this->services[$key] = true;
                    Diagnostics::record($module, 'services', 'service.called', fn (): array => [...$service, 'result' => 'observed']);
                }
            }
        } finally {
            $this->observing = false;
        }
    }

    public function reset(): void
    {
        $this->models = null;
        $this->services = [];
        $this->observing = false;
    }
}
