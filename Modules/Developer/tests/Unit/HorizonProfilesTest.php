<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use InvalidArgumentException;
use Modules\Developer\Services\HorizonProfiles;
use PHPUnit\Framework\TestCase;

class HorizonProfilesTest extends TestCase
{
    public function test_named_profiles_obey_node_cluster_memory_and_retry_budgets(): void
    {
        foreach (array_keys(HorizonProfiles::PROFILES) as $name) {
            $profile = HorizonProfiles::resolve($name, respectContainer: false);
            $workers = array_sum(array_column($profile['supervisors'], 'maxProcesses'));
            self::assertGreaterThanOrEqual(6, $workers);
            self::assertLessThanOrEqual($profile['cluster_process_cap'], $workers * $profile['hosts']);
            self::assertLessThanOrEqual($profile['ram_mb'] - $profile['reserved_mb'], $workers * $profile['peak_worker_mb_assumption']);

            foreach ($profile['supervisors'] as $supervisor) {
                self::assertGreaterThan($supervisor['timeout'], $profile['retry_after'][$supervisor['connection']]);
            }
        }
    }

    public function test_insufficient_peak_memory_budget_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        HorizonProfiles::resolve('small-shared', peakMb: 1024, respectContainer: false);
    }
}
