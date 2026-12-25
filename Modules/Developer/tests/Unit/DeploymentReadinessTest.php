<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Developer\Services\DeploymentReadiness;
use PHPUnit\Framework\TestCase;

class DeploymentReadinessTest extends TestCase
{
    public function test_missing_and_deferred_checks_never_become_release_evidence(): void
    {
        $service = new DeploymentReadiness;
        $hash = str_repeat('a', 64);
        self::assertSame('blocked', $service->evaluate([], $hash, 100000)['verdict']);
        $manifest = $this->manifest($hash, 100000);
        $manifest['checks']['owner_consumer_tests']['status'] = 'deferred';
        self::assertContains('owner_consumer_tests', $service->evaluate($manifest, $hash, 100000)['failed_or_missing']);
    }

    public function test_stale_source_future_dates_and_incomplete_architecture_are_rejected(): void
    {
        $service = new DeploymentReadiness;
        $hash = str_repeat('a', 64);
        $manifest = $this->manifest($hash, 100000);
        self::assertSame('evidence_valid', $service->evaluate($manifest, $hash, 100000)['verdict']);
        $manifest['checks']['syntax']['source_hash'] = str_repeat('b', 64);
        $manifest['checks']['frontend']['verified_at'] = gmdate(DATE_ATOM, 100001);
        $manifest['checks']['architecture']['verdict'] = 'incomplete';
        $failures = $service->evaluate($manifest, $hash, 100000)['failed_or_missing'];
        self::assertContains('syntax', $failures);
        self::assertContains('frontend', $failures);
        self::assertContains('architecture', $failures);
        self::assertSame('blocked', $service->evaluate($this->manifest($hash, 1), $hash, 100000)['verdict']);
    }

    private function manifest(string $hash, int $now): array
    {
        $checks = [];

        foreach (DeploymentReadiness::CHECKS as $name) {
            $checks[$name] = [
                'status' => 'passed',
                'source_hash' => $hash,
                'verified_at' => gmdate(DATE_ATOM, $now),
                'evidence' => 'fixture.json',
                'evidence_sha256' => str_repeat('c', 64),
                'command' => 'fixture command',
            ];
        }
        $checks['architecture'] += ['verdict' => 'ready_for_acceptance', 'blocking_findings' => 0];

        return [
            'schema_version' => 1,
            'source_hash' => $hash,
            'checks' => $checks,
        ];
    }
}
