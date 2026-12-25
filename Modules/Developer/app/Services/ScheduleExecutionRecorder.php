<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Str;
use Modules\Base\Events\ScheduledMaintenanceExecution;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Developer\Models\ScheduleExecution;
use Throwable;

/** Records real scheduler lifecycle events; writing an audit row never blocks execution. */
class ScheduleExecutionRecorder
{
    /** @var array<int, string> */
    private array $active = [];

    /** @var array<int, float> */
    private array $startedAt = [];

    public function queued(ScheduledMaintenanceExecution $event): void
    {
        try {
            $module = app(ModuleRegistry::class)->get($event->module)->moduleName;
            if ($event->status === 'running') {
                ScheduleExecution::query()
                    ->create([
                        'id' => $event->id,
                        'task_key' => hash('sha256', 'queued|' . $event->command . '|' . ($event->tenantId ?? 'central')),
                        'description' => $event->command,
                        'module' => $module,
                        'status' => 'running',
                        'trigger' => 'queued',
                        'tenant_id' => $event->tenantId,
                        'started_at' => now(),
                    ]);
            } else {
                ScheduleExecution::query()
                    ->whereKey($event->id)
                    ->where('status', 'running')
                    ->update([
                        'status' => $event->status,
                        'duration_ms' => $event->durationMs,
                        'finished_at' => now(),
                        'exit_code' => $event->exitCode,
                        'failure_type' => $event->failureType,
                    ]);
            }
        } catch (Throwable) {
            // Recording must remain independent of maintenance success.
        }
    }

    public function starting(Event $task): void
    {
        try {
            $id = (string) Str::uuid();
            $this->active[spl_object_id($task)] = $id;
            $this->startedAt[spl_object_id($task)] = microtime(true);
            ScheduleExecution::query()
                ->create([
                    'id' => $id,
                    'task_key' => ScheduleCatalog::key($task),
                    'description' => mb_substr($task->getSummaryForDisplay(), 0, 255),
                    'module' => ScheduleCatalog::metadata($task)['module'],
                    'expression' => $task->expression,
                    'timezone' => (string) ($task->timezone ?: config('app.timezone', 'UTC')),
                    'status' => 'running',
                    'trigger' => 'scheduled',
                    'tenant_id' => tenancy()->initialized ? (string) tenant()->getTenantKey() : null,
                    'started_at' => now(),
                ]);
        } catch (Throwable) {
            // Missing history table or database errors must never interrupt the scheduler.
        }
    }

    public function finished(Event $task, float $runtime): void
    {
        $this->finalize($task, ($task->exitCode ?? 0) === 0 ? 'completed' : 'failed', max(0, (int) round($runtime * 1000)));
    }

    public function failed(Event $task, Throwable $exception): void
    {
        // Store only exception class, not potentially sensitive messages, args or traces.
        $this->finalize($task, 'failed', null, $exception::class);
    }

    private function finalize(Event $task, string $status, ?int $durationMs, ?string $failure = null): void
    {
        $objectId = spl_object_id($task);
        $id = $this->active[$objectId] ?? null;
        $startedAt = $this->startedAt[$objectId] ?? null;
        unset($this->active[$objectId], $this->startedAt[$objectId]);

        try {
            // Background tasks can finish in a separate schedule:finish process.
            // Prefer this process's exact UUID; otherwise the most recent pending
            // execution with the same schedule identity, bounded to the last day.
            $query = ScheduleExecution::query()->where('status', 'running');
            $execution = $id !== null
                ? $query->whereKey($id)->first()
                : $query->where('task_key', ScheduleCatalog::key($task))
                    ->where('started_at', '>=', now()->subDay())
                    ->latest('started_at')
                    ->first();

            if ($execution === null) {
                return;
            }

            if ($durationMs === null && $startedAt !== null) {
                $durationMs = max(0, (int) round((microtime(true) - $startedAt) * 1000));
            }

            $exitCode = $task->exitCode ?? null;
            $execution->update([
                'status' => $status,
                'finished_at' => now(),
                'duration_ms' => $durationMs,
                'failure_type' => $failure,
                'exit_code' => is_numeric($exitCode) ? (int) $exitCode : null,
            ]);
        } catch (Throwable) {
            // Monitoring must not cause a second command failure.
        }
    }
}
