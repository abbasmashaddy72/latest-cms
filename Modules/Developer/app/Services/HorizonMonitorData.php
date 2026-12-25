<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Laravel\Horizon\WaitTimeCalculator;
use Modules\Base\Diagnostics\ModuleLog;
use Throwable;

/** Read-only monitor backed by Horizon's own Redis repositories. */
class HorizonMonitorData
{
    public function snapshot(string $tab): array
    {
        app(DeveloperAccess::class)->authorize('view_horizon');
        $snapshot = [
            'measured_at' => now()->toIso8601String(),
            'error' => null,
            'stats' => [],
            'rows' => [],
            'counts' => [],
        ];

        try {
            $masters = app(MasterSupervisorRepository::class)->all();
            $supervisors = app(SupervisorRepository::class)->all();
            $jobs = app(JobRepository::class);
            $metrics = app(MetricsRepository::class);
            $workload = app(WorkloadRepository::class);
            $processes = collect($supervisors)->sum(fn ($supervisor): int => (int) collect($supervisor->processes ?? [])->sum());
            $waits = collect(app(WaitTimeCalculator::class)->calculate());

            $snapshot['stats'] = [
                'status' => $this->horizonStatus($masters, $supervisors, $processes),
                'masters' => count($masters),
                'supervisors' => count($supervisors),
                'paused' => collect($masters)->where('status', 'paused')->count(),
                'processes' => $processes,
                'jobs_per_minute' => $metrics->jobsProcessedPerMinute(),
                'recent_jobs' => $jobs->countRecent(),
                'failed_jobs' => $jobs->countRecentlyFailed(),
                'pending_jobs' => $jobs->countPending(),
                'max_wait' => (int) ($waits->max() ?? 0),
                'max_wait_queue' => (string) ($waits->sortDesc()->keys()->first() ?? '—'),
            ];

            switch ($tab) {
                case 'workload':
                    $snapshot['rows'] = collect($workload->get())
                        ->sortByDesc('length')
                        ->take(50)
                        ->map(fn (array $row): array => [
                            'name' => (string) ($row['name'] ?? '—'),
                            'length' => (int) ($row['length'] ?? 0),
                            'wait' => (int) ($row['wait'] ?? 0),
                            'processes' => (int) ($row['processes'] ?? 0),
                        ])->values()
                        ->all();

                    break;

                case 'supervisors':
                    $snapshot['rows'] = collect($supervisors)
                        ->sortBy('name')
                        ->take(100)
                        ->map(fn ($item): array => [
                            'name' => (string) ($item->name ?? '—'),
                            'master' => (string) ($item->master ?? '—'),
                            'status' => (string) ($item->status ?? 'unknown'),
                            'processes' => (int) collect($item->processes ?? [])->sum(),
                            'queues' => implode(', ', array_map('strval', is_array($item->options['queue'] ?? null) ? $item->options['queue'] : explode(',', (string) ($item->options['queue'] ?? '')))),
                            'balance' => (string) ($item->options['balance'] ?? '—'),
                        ])->values()
                        ->all();

                    break;

                case 'jobs':
                case 'failed':
                    $groups = $tab === 'failed' ? ['failed' => $jobs->getFailed(-1)] : [
                        'recent' => $jobs->getRecent(-1),
                        'pending' => $jobs->getPending(-1),
                        'completed' => $jobs->getCompleted(-1),
                        'silenced' => $jobs->getSilenced(-1),
                    ];

                    foreach ($groups as $status => $records) {
                        foreach (collect($records)->take(25) as $record) {
                            $snapshot['rows'][] = $this->jobRow($record, $status);
                        }
                    }

                    break;

                case 'metrics':
                    $snapshot['rows'] = collect($metrics->measuredQueues())
                        ->take(50)
                        ->map(fn (string $name): array => [
                            'name' => $name,
                            'throughput' => $metrics->throughputForQueue($name),
                            'runtime' => round($metrics->runtimeForQueue($name), 1),
                        ])->values()
                        ->all();
                    $snapshot['job_metrics'] = collect($metrics->measuredJobs())
                        ->take(50)
                        ->map(fn (string $name): array => [
                            'name' => $name,
                            'throughput' => $metrics->throughputForJob($name),
                            'runtime' => round($metrics->runtimeForJob($name), 1),
                        ])->values()
                        ->all();

                    break;
            }
        } catch (Throwable $exception) {
            ModuleLog::exception('developer', 'monitoring', 'snapshot_failed', $exception);
            $snapshot['error'] = __('developer::dashboard.monitor.horizon_unavailable');
        }

        return $snapshot;
    }

    /** A master process is not evidence that any workers are processing jobs. */
    private function horizonStatus(array $masters, array $supervisors, int $processes): string
    {
        if ($masters === []) {
            return 'inactive';
        }

        $paused = collect($masters)
            ->filter(fn ($master): bool => ($master->status ?? null) === 'paused')
            ->count();

        if ($paused === count($masters)) {
            return 'paused';
        }

        if ($paused > 0) {
            return 'partially_paused';
        }

        return $supervisors === [] || $processes === 0 ? 'no_workers' : 'running';
    }

    private function jobRow(object $job, string $group): array
    {
        // Never expose raw payloads, exception traces, or tenant job arguments in the panel.
        return [
            'id' => (string) ($job->id ?? ''),
            'name' => (string) ($job->name ?? '—'),
            'status' => (string) ($job->status ?? $group),
            'group' => $group,
            'connection' => (string) ($job->connection ?? '—'),
            'queue' => (string) ($job->queue ?? '—'),
            'failed_at' => (string) ($job->failed_at ?? ''),
            'completed_at' => (string) ($job->completed_at ?? ''),
            'retried' => ! empty($job->retried_by) ? 'Yes' : 'No',
        ];
    }
}
