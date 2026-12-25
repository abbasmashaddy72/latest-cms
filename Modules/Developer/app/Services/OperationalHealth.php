<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Carbon\CarbonImmutable;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Modules\Developer\Models\Deployment;
use Modules\Developer\Models\Issue;
use Throwable;

class OperationalHealth
{
    public function snapshot(): array
    {
        app(DeveloperAccess::class)->authorize();
        $result = [
            'measured_at' => now()->toIso8601String(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'release' => config('custom.version', 'unknown'),
            'profile' => config('horizon.profile'),
            'diagnostics' => app(DiagnosticConfiguration::class)->effective(),
            'queue_configuration' => app(QueueSafety::class)->inspect((array) config('horizon.profile'), (array) config('queue.connections'), (array) config('horizon.waits')),
            'queue' => ['status' => 'unknown', 'reason' => 'No current worker heartbeat measured.'],
            'scheduler' => ['status' => 'unknown', 'reason' => 'No scheduler heartbeat measured.'],
            'mail' => ['status' => 'not_probed', 'reason' => 'No live message sent by health inspection.'],
        ];

        foreach (['filament/filament', 'livewire/livewire', 'laravel/horizon', 'laravel/pulse'] as $package) {
            $result['packages'][$package] = InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : 'unavailable';
        }

        $this->checkDatabase($result);
        $this->checkDeployments($result);
        $this->checkHorizon($result);
        $this->checkPulse($result);
        $this->checkRedis($result);

        $result['storage'] = [
            'driver' => config('filesystems.disks.' . config('filesystems.default') . '.driver'),
            'status' => 'not_probed',
            'reason' => 'No test objects written by health inspection.',
        ];
        $result['tenant_database'] = ['status' => 'not_probed', 'reason' => 'Central health does not switch into customer databases.'];

        return $result;
    }

    private function checkDatabase(array &$result): void
    {
        try {
            (new Issue)->getConnection()->select('select 1');
            $result['database'] = ['status' => 'reachable'];
            $result['incidents'] = Issue::query()->whereIn('status', ['open', 'regression'])->count();
            $result['performance'] = [
                'open' => Issue::query()
                    ->where('kind', 'performance')
                    ->whereNotIn('status', ['fixed', 'ignored'])
                    ->count(),
                'basis' => 'persisted significant threshold events',
            ];
        } catch (Throwable) {
            $result['database'] = ['status' => 'unavailable'];
        }
    }

    private function checkDeployments(array &$result): void
    {
        try {
            $result['deployment_history'] = Deployment::query()
                ->latest('id')
                ->limit(10)
                ->get(['release', 'commit_reference', 'source_hash', 'state', 'created_at'])
                ->toArray();
        } catch (Throwable) {
            $result['deployment_history'] = ['status' => 'unavailable', 'reason' => 'Deployment receipts are not available.'];
        }
    }

    private function checkHorizon(array &$result): void
    {
        if (app(DeveloperAccess::class)->allows('view_horizon')) {
            try {
                $masters = app(MasterSupervisorRepository::class)->all();
                $supervisors = app(SupervisorRepository::class)->all();
                $workerCount = collect($supervisors)->sum(fn ($supervisor): int => (int) collect($supervisor->processes ?? [])->sum());
                $pausedCount = collect($masters)->where('status', 'paused')->count();
                $status = count($masters) === 0 ? 'no_active_supervisor'
                    : ($pausedCount === count($masters) ? 'paused'
                        : ($pausedCount > 0 ? 'partially_paused' : ($workerCount === 0 ? 'no_workers' : 'running')));
                $result['horizon'] = [
                    'status' => $status,
                    'masters' => count($masters),
                    'worker_processes' => $workerCount,
                ];
                $result['horizon']['supervisors'] = array_map(fn ($supervisor): array => [
                    'name' => $supervisor->name,
                    'status' => $supervisor->status,
                    'processes' => $supervisor->processes,
                    'queues' => $supervisor->options['queue'] ?? null,
                    'timeout' => $supervisor->options['timeout'] ?? null,
                ], $supervisors);
                $result['queue'] = [
                    'status' => count($masters) ? 'supervisors_detected' : 'unknown',
                    'wait_thresholds' => config('horizon.waits'),
                    'capacity' => 'not_measured',
                ];
            } catch (Throwable) {
                $result['horizon'] = ['status' => 'unavailable'];
            }
        } else {
            $result['horizon'] = ['status' => 'denied', 'reason' => 'view_horizon permission required.'];
        }
    }

    private function checkPulse(array &$result): void
    {
        if (app(DeveloperAccess::class)->allows('view_pulse')) {
            try {
                $configuredConnection = config('pulse.storage.database.connection');
                $database = DB::connection(($configuredConnection ? $configuredConnection : config('base.central_connection', config('database.default'))));
                $summary = $database->table('pulse_entries')
                    ->where('timestamp', '>=', now()->subHour()->timestamp)
                    ->selectRaw('type, COUNT(*) AS samples, MAX(value) AS maximum, AVG(value) AS average')
                    ->groupBy('type')
                    ->limit(30)
                    ->get();
                $result['pulse'] = [
                    'status' => $summary->isEmpty() ? 'no_recent_samples' : 'stored_metrics_available',
                    'window' => 'last_hour',
                    'summary' => $summary->all(),
                    'basis' => 'stored Pulse sample aggregates; sampling does not establish full workload capacity',
                ];
            } catch (Throwable) {
                $result['pulse'] = ['status' => 'unavailable'];
            }
        } else {
            $result['pulse'] = ['status' => 'denied', 'reason' => 'view_pulse permission required.'];
        }
    }

    private function checkRedis(array &$result): void
    {
        try {
            $result['redis'] = ['status' => Redis::connection()->ping() ? 'reachable' : 'unavailable'];
            $heartbeat = Cache::get('developer:scheduler:heartbeat');
            $result['scheduler'] = $heartbeat && CarbonImmutable::parse($heartbeat['at'])->gt(now()->subMinutes(3)) ? ['status' => 'recent_heartbeat', ...$heartbeat] : ['status' => 'unknown', 'reason' => 'No recent shared scheduler heartbeat.'];
        } catch (Throwable) {
            $result['redis'] = ['status' => 'unavailable'];
        }
    }
}
