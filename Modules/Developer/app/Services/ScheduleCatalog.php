<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Closure;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Developer\Models\ScheduleExecution;
use Modules\Tenant\Jobs\RunScheduledMaintenance;
use ReflectionFunction;
use ReflectionProperty;
use Symfony\Component\Console\Command\Command;
use Throwable;

class ScheduleCatalog
{
    public static function key(Event $event): string
    {
        return hash('sha256', $event->expression . '|' . $event->getSummaryForDisplay() . '|' . ($event->timezone ?? ''));
    }

    public static function owner(string $summary): string
    {
        return self::metadata($summary)['module'];
    }

    /** @return array{module: string, kind: string, signature: string, description: string, class: ?string} */
    public static function metadata(Event|string $task): array
    {
        $summary = $task instanceof Event ? $task->getSummaryForDisplay() : $task;
        $commandLine = $task instanceof Event ? $task->command : $summary;
        $tokens = str_getcsv((string) $commandLine, ' ', "'", '\\');
        $commands = Artisan::all();
        $command = null;
        foreach ($tokens as $token) {
            if (! is_string($token)) {
                continue;
            }
            $token = trim($token, '"\'');
            if (isset($commands[$token])) {
                $command = $commands[$token];
                break;
            }
        }
        $class = $command ? $command::class : (class_exists($summary) ? $summary : null);
        $kind = match (true) {
            $command !== null || ($class !== null && is_subclass_of($class, Command::class)) => 'command',
            $class !== null && is_subclass_of($class, ShouldQueue::class) => 'job',
            $class !== null => 'callback',
            default => 'process',
        };
        $sourceFile = null;
        if ($task instanceof CallbackEvent) {
            $callback = (new ReflectionProperty($task, 'callback'))->getValue($task);
            $kind = 'callback';
            if ($callback instanceof Closure) {
                $reflection = new ReflectionFunction($callback);
                $sourceFile = $reflection->getFileName() ?: null;
                $captures = $reflection->getStaticVariables();
                if (isset($captures['job'])) {
                    $job = $captures['job'];
                    $class = is_object($job) ? $job::class : (is_string($job) ? $job : null);
                    $kind = 'job';
                    if ($job instanceof RunScheduledMaintenance) {
                        $command = $commands[$job->command] ?? null;
                        $class = $command ? $command::class : $class;
                    }
                }
            } elseif (is_array($callback)) {
                $class = is_object($callback[0]) ? $callback[0]::class : $callback[0];
            } elseif (is_object($callback)) {
                $class = $callback::class;
            } elseif (is_string($callback)) {
                if (str_contains($callback, '::') && class_exists(explode('::', $callback, 2)[0])) {
                    $class = explode('::', $callback, 2)[0];
                } elseif (function_exists($callback)) {
                    $sourceFile = (new ReflectionFunction($callback))->getFileName() ?: null;
                }
            }
        } elseif ($class === null && class_exists($summary)) {
            $class = $summary;
            $kind = is_subclass_of($class, ShouldQueue::class) ? 'job' : 'callback';
        }
        $module = $class !== null && ! str_starts_with($class, 'App\\') ? 'Framework' : 'Application';
        foreach (app(ModuleRegistry::class)->all() as $definition) {
            if (($class !== null && str_starts_with($class, 'Modules\\' . $definition->moduleName . '\\'))
                || ($sourceFile !== null && str_starts_with($sourceFile, module_path($definition->moduleName) . DIRECTORY_SEPARATOR))) {
                $module = $definition->moduleName;
                break;
            }
        }

        return [
            'module' => $module,
            'kind' => $kind,
            'signature' => $command?->getName() ?? $summary,
            'description' => $command?->getDescription() ?? ($task instanceof Event ? ($task->description ?? '') : ''),
            'class' => $class,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function registered(): array
    {
        app(DeveloperAccess::class)->authorize('view_horizon');
        $events = app(Schedule::class)->events();
        $keys = array_map(self::key(...), $events);
        // Aggregates are not limited by the visible history page's 100-row window.
        $lastStarts = ScheduleExecution::query()
            ->whereIn('task_key', $keys)
            ->selectRaw('task_key, MAX(started_at) as last_started_at')
            ->groupBy('task_key')
            ->pluck('last_started_at', 'task_key');
        $lastSuccesses = ScheduleExecution::query()
            ->whereIn('task_key', $keys)
            ->where('status', 'completed')
            ->selectRaw('task_key, MAX(finished_at) as last_success_at')
            ->groupBy('task_key')
            ->pluck('last_success_at', 'task_key');
        $latest = ScheduleExecution::query()
            ->whereIn('task_key', $keys)
            ->whereIn('started_at', $lastStarts->values()->all())
            ->latest('started_at')
            ->get()
            ->filter(fn (ScheduleExecution $run): bool => (string) ($lastStarts->get($run->task_key) ?? '') === $run->getRawOriginal('started_at'))
            ->unique('task_key')
            ->keyBy('task_key');
        $rows = [];

        foreach ($events as $event) {
            $metadata = self::metadata($event);
            $key = self::key($event);
            $last = $latest->get($key);
            $timezone = (string) ($event->timezone ?: config('app.timezone', 'UTC'));

            try {
                $next = CronExpression::factory($event->expression)->getNextRunDate('now', 0, false, $timezone)->format('Y-m-d H:i:s');
            } catch (Throwable) {
                $next = __('developer::enum_labels.issue_status.unknown');
            }
            $rows[$key] = [
                'key' => $key,
                ...$metadata,
                'name' => $metadata['signature'],
                'expression' => $event->expression,
                'timezone' => $timezone,
                'next_run' => $next,
                'last_run' => $last?->started_at?->format('Y-m-d H:i:s') ?? __('developer::enum_labels.issue_status.not_recorded'),
                'last_success' => $lastSuccesses->get($key) ?: __('developer::labels.schedule_statuses.not_recorded'),
                'last_status' => $last === null ? 'not_recorded' : $last->status,
            ];
        }

        return array_values($rows);
    }

    /** @return array<int, array<string, mixed>> */
    public function commands(string $filter = ''): array
    {
        app(DeveloperAccess::class)->authorize('view_horizon');
        $all = Cache::remember(
            'developer:available_artisan_commands',
            now()->addMinutes(5),
            function (): array {
                return collect(Artisan::all())
                    ->map(fn ($command, string $name): array => [
                        'name' => $name,
                        'module' => self::metadata($command::class)['module'],
                        'kind' => 'command',
                        'description' => mb_substr($command->getDescription(), 0, 180),
                    ])
                    ->sortBy('name')
                    ->values()
                    ->all();
            }
        );

        return collect($all)
            ->filter(fn (array $command): bool => $filter === '' || str_contains(strtolower($command['name']), strtolower($filter)))
            ->values()
            ->all();
    }

    public function history(?string $status = null, ?string $module = null): array
    {
        app(DeveloperAccess::class)->authorize('view_horizon');

        return ScheduleExecution::query()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($module, fn ($query) => $query->where('module', $module))
            ->latest('started_at')
            ->limit(100)
            ->get([
                'id',
                'description',
                'module',
                'status',
                'trigger',
                'tenant_id',
                'started_at',
                'finished_at',
                'duration_ms',
                'exit_code',
                'failure_type',
            ])
            ->map(fn (ScheduleExecution $run): array => [
                'name' => $run->description,
                'module' => $run->module ?: '—',
                'status' => $run->status === 'running' && $run->started_at->lt(now()->subHours(2)) ? 'stale_running' : $run->status,
                'trigger' => $run->trigger,
                'tenant' => $run->tenant_id ?: 'Central',
                'started' => $run->started_at->format('Y-m-d H:i:s'),
                'finished' => $run->finished_at?->format('Y-m-d H:i:s') ?? '—',
                'duration' => $run->duration_ms === null ? '—' : $run->duration_ms . ' ms',
                'exit' => $run->exit_code ?? '—',
                'failure' => $run->failure_type ?? '—',
            ])->all();
    }
}
