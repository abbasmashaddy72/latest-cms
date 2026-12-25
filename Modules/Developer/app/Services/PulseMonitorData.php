<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Carbon\CarbonInterval;
use Illuminate\Support\Collection;
use Laravel\Pulse\Facades\Pulse;
use Modules\Base\Diagnostics\ModuleLog;
use Throwable;

/** Uses Pulse's storage/aggregation API rather than querying its tables directly. */
class PulseMonitorData
{
    public const TYPES = [
        'requests' => ['slow_request', 'slow_outgoing_request'],
        'queries' => ['slow_query'],
        'exceptions' => ['exception'],
        'jobs' => ['slow_job'],
        'cache' => ['cache_hit', 'cache_miss', 'user_request', 'user_job'],
    ];

    public function snapshot(string $tab, string $period): array
    {
        app(DeveloperAccess::class)->authorize('view_pulse');
        $hours = [
            '1_hour' => 1,
            '6_hours' => 6,
            '24_hours' => 24,
            '7_days' => 168,
        ][$period] ?? 1;
        $interval = CarbonInterval::hours($hours);
        $snapshot = [
            'measured_at' => now()->toIso8601String(),
            'error' => null,
            'totals' => [],
            'groups' => [],
            'period_hours' => $hours,
            'recording_enabled' => (bool) config('pulse.enabled', true),
        ];

        try {
            // Counts are recorded samples and may be affected by each recorder's sampling rate.
            foreach (['slow_request', 'slow_query', 'exception', 'slow_job', 'slow_outgoing_request', 'cache_hit', 'cache_miss'] as $type) {
                $total = Pulse::aggregateTotal($type, 'count', $interval);
                $snapshot['totals'][$type] = $total instanceof Collection ? $total->sum() : (float) $total;
            }

            if ($tab === 'jobs') {
                // Queue recorders write bucket-only measurements; use Pulse's graph API.
                $queues = Pulse::graph(['queued', 'processing', 'processed', 'released', 'failed'], 'count', $interval);
                $snapshot['groups']['queue_events'] = $queues->map(function ($readings, $queue): array {
                    $totals = collect($readings)->map(fn ($series): float => (float) collect($series)->sum());

                    return [
                        'key' => (string) $queue,
                        'count' => (int) $totals->sum(),
                        'max' => (float) collect($readings)
                            ->flatMap(fn ($series) => collect($series)->values())
                            ->max(),
                    ];
                })
                    ->sortByDesc('count')
                    ->take(20)
                    ->values()
                    ->all();
            }

            if ($tab !== 'overview' && $tab !== 'native') {
                foreach (self::TYPES[$tab] ?? [] as $type) {
                    $aggregates = in_array($type, ['cache_hit', 'cache_miss', 'user_request', 'user_job'], true) ? ['count'] : ['count', 'max'];
                    $snapshot['groups'][$type] = Pulse::aggregate($type, $aggregates, $interval, 'count', 'desc', 20)
                        ->map(fn ($row): array => [
                            'key' => $this->label((string) ($row->key ?? '')),
                            'count' => (int) ($row->count ?? 0),
                            'max' => isset($row->max) ? ($type === 'exception' ? date('Y-m-d H:i:s', (int) $row->max) : round((float) $row->max, 1)) : null,
                        ])->values()
                        ->all();
                }
            }
        } catch (Throwable $exception) {
            ModuleLog::exception('developer', 'monitoring', 'snapshot_failed', $exception);
            $snapshot['error'] = __('developer::dashboard.monitor.pulse_unavailable');
        }

        return $snapshot;
    }

    private function label(string $key): string
    {
        $parts = json_decode($key, true);

        if (is_array($parts)) {
            $key = implode(' · ', array_map(fn ($part): string => is_scalar($part) ? (string) $part : '…', $parts));
        }

        // Keep the monitor compact. Native Pulse provides the original detailed investigation UI.
        return mb_strimwidth($key, 0, 180, '…');
    }
}
