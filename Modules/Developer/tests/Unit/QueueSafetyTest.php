<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Developer\Services\HorizonProfiles;
use Modules\Developer\Services\QueueSafety;
use PHPUnit\Framework\TestCase;

class QueueSafetyTest extends TestCase
{
    public function test_current_connections_and_balancing_are_validated(): void
    {
        [$profile, $connections, $waits] = $this->inputs();
        self::assertSame('configuration_valid', (new QueueSafety)->inspect($profile, $connections, $waits)['status']);
        $connections['redis']['retry_after'] = 90;
        $connections['redis']['after_commit'] = false;
        $codes = array_column((new QueueSafety)->inspect($profile, $connections, $waits)['findings'], 'code');
        self::assertContains('unsafe_timeout_retry_order', $codes);
        self::assertContains('dispatch_before_commit', $codes);
    }

    public function test_minimum_processes_and_missing_wait_thresholds_are_rejected(): void
    {
        [$profile, $connections, $waits] = $this->inputs();
        $profile['supervisors']['supervisor-bulk']['minProcesses'] = 0;
        unset($waits['redis:mail']);
        $codes = array_column((new QueueSafety)->inspect($profile, $connections, $waits)['findings'], 'code');
        self::assertContains('invalid_process_allocation', $codes);
        self::assertContains('missing_starvation_threshold', $codes);
    }

    public function test_negative_minimum_processes_are_rejected_for_fixed_supervisors(): void
    {
        [$profile, $connections, $waits] = $this->inputs();
        $profile['supervisors']['supervisor-bulk']['balance'] = false;
        $profile['supervisors']['supervisor-bulk']['minProcesses'] = -1;

        self::assertContains('invalid_process_allocation', array_column((new QueueSafety)->inspect($profile, $connections, $waits)['findings'], 'code'));
    }

    private function inputs(): array
    {
        $profile = HorizonProfiles::resolve('small-shared', respectContainer: false);
        $connections = [];
        $waits = [];

        foreach ($profile['supervisors'] as $supervisor) {
            $connection = $supervisor['connection'];
            $connections[$connection] = [
                'driver' => 'redis',
                'retry_after' => $profile['retry_after'][$connection],
                'after_commit' => true,
            ];

            foreach ($supervisor['queue'] as $queue) {
                $waits[$connection . ':' . $queue] = 60;
            }
        }

        return [$profile, $connections, $waits];
    }
}
