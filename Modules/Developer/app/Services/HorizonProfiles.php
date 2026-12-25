<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use InvalidArgumentException;
use Modules\Base\Enums\QueueName;
use Throwable;

class HorizonProfiles
{
    public const PROFILES = [
        'small-shared' => [2, 4096, 'shared'],
        'medium-shared' => [4, 8192, 'shared'],
        'large-shared' => [8, 16384, 'shared'],
        'small-dedicated' => [2, 4096, 'dedicated'],
        'medium-dedicated' => [4, 8192, 'dedicated'],
        'large-dedicated' => [8, 16384, 'dedicated'],
    ];

    public static function resolve(
        string $profile,
        ?int $cpu = null,
        ?int $ramMb = null,
        int $hosts = 1,
        int $clusterWorkers = 32,
        int $peakMb = 256,
        bool $respectContainer = true,
        ?string $hostMode = null,
        ?int $reserveMb = null,
    ): array {
        $base = self::PROFILES[$profile] ?? ($profile === 'custom' ? [$cpu, $ramMb, 'dedicated'] : null);

        if (! $base || ! $base[0] || ! $base[1] || $hosts < 1 || $hosts > 100 || $clusterWorkers < 6 * $hosts || $peakMb < 128 || $peakMb > 4096) {
            throw new InvalidArgumentException('A valid profile, measured worker memory and cluster budget are required.');
        }

        [$cores, $ram, $mode] = $base;
        $mode = $hostMode ?? $mode;

        if (! in_array($mode, ['shared', 'dedicated'], true)) {
            throw new InvalidArgumentException('Host mode must be shared or dedicated.');
        }

        $cores = $cpu ?? $cores;
        $ram = $ramMb ?? $ram;

        if ($cores < 2 || $cores > 128 || $ram < 4096 || $ram > 1048576) {
            throw new InvalidArgumentException('CPU/RAM are outside supported host budgets.');
        }

        if ($respectContainer) {
            $quota = self::readContainerLimit('/sys/fs/cgroup/cpu.max');

            if ($quota && preg_match('/^(\d+)\s+(\d+)/', $quota, $matches) && (int) $matches[2] > 0) {
                $cores = min($cores, max(1, (int) floor((int) $matches[1] / (int) $matches[2])));
            }

            $limit = trim((string) self::readContainerLimit('/sys/fs/cgroup/memory.max'));

            if (ctype_digit($limit)) {
                $ram = min($ram, (int) floor((int) $limit / 1048576));
            }
        }

        $reserve = $reserveMb ?? ($mode === 'shared'
            ? max(2048, (int) ceil($ram * 0.60))
            : max(768, (int) ceil($ram * 0.20)));

        if ($reserve < ($mode === 'shared' ? 2048 : 768) || $reserve >= $ram) {
            throw new InvalidArgumentException('Measured OS/web/database/Redis reserve exceeds the effective host budget or omits minimum headroom.');
        }

        $memory = $ram - $reserve;
        $workers = min(
            max(1, $cores * 3),
            (int) floor($memory / $peakMb),
            (int) floor($clusterWorkers / $hosts),
        );

        if ($workers < 6) {
            throw new InvalidArgumentException('Host/container budget cannot safely isolate critical, delivery, bulk, long, payment and provisioning work.');
        }

        $common = [
            'connection' => 'redis',
            'balance' => false,
            'maxTime' => 1800,
            'maxJobs' => 100,
            'memory' => $peakMb,
            'tries' => 3,
            'backoff' => [10, 60, 300],
            'nice' => 0,
        ];

        /*
         * Six isolated workload supervisors reserve six worker slots.
         * Delivery and bulk receive at least one slot each.
         */
        $bulkWorkers = max(1, $workers - 5);

        $supervisors = [
            'supervisor-critical' => [
                ...$common,
                'queue' => [QueueName::Critical->value],
                'maxProcesses' => 1,
                'timeout' => 120,
            ],

            'supervisor-delivery' => [
                ...$common,
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                'queue' => [QueueName::Mail->value, QueueName::Notifications->value, QueueName::Default->value],
                'minProcesses' => 1,
                'maxProcesses' => 1,
                'timeout' => 120,
                'balanceMaxShift' => 1,
                'balanceCooldown' => 5,
            ],

            'supervisor-bulk' => [
                ...$common,
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                'queue' => [
                    QueueName::AI->value,
                    QueueName::Imports->value,
                    QueueName::Exports->value,
                    QueueName::Reports->value,
                    QueueName::Low->value,
                ],
                'minProcesses' => 1,
                'maxProcesses' => $bulkWorkers,
                'timeout' => 600,
                'balanceMaxShift' => 1,
                'balanceCooldown' => 5,
            ],

            'supervisor-long' => [
                ...$common,
                'connection' => 'redis_long',
                'queue' => [QueueName::Long->value],
                'maxProcesses' => 1,
                'timeout' => 1800,
            ],

            'supervisor-payments' => [
                ...$common,
                'connection' => 'central_payments',
                'queue' => [QueueName::Payments->value],
                'maxProcesses' => 1,
                'timeout' => 90,
            ],

            'supervisor-provisioning' => [
                ...$common,
                'connection' => 'central_provisioning',
                'queue' => [QueueName::Provisioning->value],
                'maxProcesses' => 1,
                'timeout' => 1800,
                'maxJobs' => 10,
            ],
        ];

        /*
         * Horizon's auto-balancing minimum is per queue.
         * If the process budget cannot cover those minimums,
         * use strict priority scheduling for that supervisor.
         */
        foreach (['supervisor-delivery', 'supervisor-bulk'] as $name) {
            $supervisor = &$supervisors[$name];

            if ($supervisor['maxProcesses'] < count($supervisor['queue']) * $supervisor['minProcesses']) {
                $supervisor['balance'] = false;
                unset(
                    $supervisor['autoScalingStrategy'],
                    $supervisor['minProcesses'],
                    $supervisor['balanceMaxShift'],
                    $supervisor['balanceCooldown'],
                );
            }

            unset($supervisor);
        }

        $configured = array_sum(array_column($supervisors, 'maxProcesses'));

        if ($configured * $peakMb > $memory || $configured * $hosts > $clusterWorkers) {
            throw new InvalidArgumentException('The minimum workload isolation exceeds the available cluster budget.');
        }

        return [
            'profile' => $profile,
            'mode' => $mode,
            'cpu' => $cores,
            'ram_mb' => $ram,
            'reserved_mb' => $reserve,
            'peak_worker_mb_assumption' => $peakMb,
            'cpu_concurrency_assumption' => 'up to three I/O workers per core; measure CPU before deployment',
            'hosts' => $hosts,
            'cluster_process_cap' => $clusterWorkers,
            'node_process_cap' => $configured,
            'capacity_evidence' => 'configuration_only; replace memory assumption with measured peaks',
            'retry_after' => [
                'redis' => 660,
                'redis_long' => 1900,
                'central_payments' => 120,
                'central_provisioning' => 1900,
            ],
            'supervisors' => $supervisors,
        ];
    }

    private static function readContainerLimit(string $path): ?string
    {
        if (! is_readable($path)) {
            return null;
        }

        try {
            $content = file_get_contents($path);
        } catch (Throwable) {
            return null;
        }

        return is_string($content) ? $content : null;
    }
}
