<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

class QueueSafety
{
    public function inspect(array $profile, array $connections, array $waits): array
    {
        $findings = [];
        $processes = 0;
        $owned = [];

        foreach ($profile['supervisors'] ?? [] as $name => $supervisor) {
            $processes += (int) ($supervisor['maxProcesses'] ?? 0);

            foreach ($this->supervisorWarnings($supervisor, $connections, $waits, $owned) as $code) {
                $findings[] = ['supervisor' => (string) $name, 'code' => $code];
            }
        }

        if ($this->exceedsProcessBudget($profile, $processes)) {
            $findings[] = ['supervisor' => 'cluster', 'code' => 'process_budget_exceeded'];
        }

        return [
            'status' => $findings === [] ? 'configuration_valid' : 'blocked',
            'findings' => $findings,
            'capacity' => 'unmeasured; configuration validity is not workload acceptance',
        ];
    }

    private function supervisorWarnings(array $supervisor, array $connections, array $waits, array &$owned): array
    {
        $connection = $supervisor['connection'] ?? '';
        $configuration = $connections[$connection] ?? [];
        $codes = $this->connectionWarnings($supervisor, $configuration);
        $queues = (array) ($supervisor['queue'] ?? []);

        if ($this->invalidProcessAllocation($supervisor, $queues)) {
            $codes[] = 'invalid_process_allocation';
        }

        foreach ($queues as $queue) {
            $key = $connection . ':' . $queue;

            if (isset($owned[$key])) {
                $codes[] = 'duplicate_queue_ownership';
            }
            $owned[$key] = true;

            if (! isset($waits[$key]) || ! is_numeric($waits[$key]) || $waits[$key] <= 0) {
                $codes[] = 'missing_starvation_threshold';
            }
        }

        return array_unique($codes);
    }

    private function connectionWarnings(array $supervisor, array $configuration): array
    {
        $codes = [];
        $timeout = (int) ($supervisor['timeout'] ?? 0);
        $retry = (int) ($configuration['retry_after'] ?? 0);

        if (($configuration['driver'] ?? null) !== 'redis') {
            $codes[] = 'horizon_requires_redis';
        }

        if ($timeout < 1 || $retry < $timeout + 10) {
            $codes[] = 'unsafe_timeout_retry_order';
        }

        if (($configuration['after_commit'] ?? false) !== true) {
            $codes[] = 'dispatch_before_commit';
        }

        return $codes;
    }

    private function invalidProcessAllocation(array $supervisor, array $queues): bool
    {
        $maximum = (int) ($supervisor['maxProcesses'] ?? 0);

        return $maximum < 1
            || $queues === []
            || (int) ($supervisor['minProcesses'] ?? 1) < 1
            || ($supervisor['balance'] ?? false) === 'auto'
                && (int) ($supervisor['minProcesses'] ?? 1) * count($queues) > $maximum;
    }

    private function exceedsProcessBudget(array $profile, int $processes): bool
    {
        return $processes < 1
            || $processes > (int) ($profile['node_process_cap'] ?? 0)
            || $processes * (int) ($profile['hosts'] ?? 1) > (int) ($profile['cluster_process_cap'] ?? 0);
    }
}
