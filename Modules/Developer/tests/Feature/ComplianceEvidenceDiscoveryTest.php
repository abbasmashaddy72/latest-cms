<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Str;
use Modules\Developer\Services\AcceptanceEvidence;
use Tests\TestCase;

class ComplianceEvidenceDiscoveryTest extends TestCase
{
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            @unlink($directory . '/manifest.json');
            @unlink($directory . '/receipt.json');
            @rmdir($directory);
        }
        parent::tearDown();
    }

    public function test_auto_discovery_merges_distinct_checks_and_prefers_newest_failure(): void
    {
        $hash = str_repeat('e', 64);
        $this->fixture($hash, 'tenancy.switching', 'passed', now()->subMinutes(5)->toIso8601String());
        $this->fixture($hash, 'tenancy.switching', 'failed', now()->toIso8601String());
        $this->fixture($hash, 'acceptance.full_suite', 'passed', now()->toIso8601String());

        $result = app(AcceptanceEvidence::class)->read(null, $hash);
        self::assertSame([], $result['problems']);
        self::assertCount(3, $result['manifests']);
        self::assertSame('failed', $result['checks']['tenancy.switching']['status']);
        self::assertSame('passed', $result['checks']['acceptance.full_suite']['status']);
    }

    public function test_wrong_source_cannot_be_used_as_current_evidence(): void
    {
        $this->fixture(str_repeat('e', 64), 'tenancy.switching', 'passed', now()->toIso8601String());

        $result = app(AcceptanceEvidence::class)->read(null, str_repeat('f', 64));
        self::assertSame([], $result['checks']);
        self::assertSame([], $result['manifests']);
        self::assertNotEmpty($result['notice']);
    }

    private function fixture(string $hash, string $id, string $status, string $generated): void
    {
        $root = storage_path('generated/evidence/acceptance');
        $directory = $root . '/fixture-' . Str::uuid();

        if (! is_dir($root)) {
            mkdir($root, 0755, true);
        }
        mkdir($directory, 0755);
        $this->directories[] = $directory;
        $relative = 'storage/generated/evidence/acceptance/' . basename($directory);
        $receipt = [
            'schema_version' => 1,
            'producer' => 'insure360-acceptance-runner.v1',
            'source_hash' => $hash,
            'generated_at' => $generated,
            'checks' => [[
                'id' => $id,
                'status' => $status,
                'command' => 'fixture verified runner',
                'assertions' => 1,
            ]],
        ];
        file_put_contents($directory . '/receipt.json', json_encode($receipt, JSON_THROW_ON_ERROR));
        $manifest = [
            'schema_version' => 1,
            'source_hash' => $hash,
            'artifacts' => [[
                'path' => $relative . '/receipt.json',
                'sha256' => hash_file('sha256', $directory . '/receipt.json'),
            ]],
        ];
        file_put_contents($directory . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    }
}
