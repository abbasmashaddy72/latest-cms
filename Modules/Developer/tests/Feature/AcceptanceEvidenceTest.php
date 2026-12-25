<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Str;
use Modules\Developer\Services\AcceptanceEvidence;
use Tests\TestCase;

class AcceptanceEvidenceTest extends TestCase
{
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_stale_wrong_source_and_wrong_producer_evidence_cannot_pass(): void
    {
        foreach ([
            ['generated_at' => now()->subDays(2)->toIso8601String()],
            ['source_hash' => str_repeat('b', 64)],
            ['producer' => 'manual-label'],
        ] as $overrides) {
            $result = app(AcceptanceEvidence::class)->read($this->fixture($overrides), str_repeat('a', 64));
            self::assertSame([], $result['checks']);
            self::assertNotEmpty($result['problems']);
        }
    }

    public function test_non_integer_assertions_and_duplicate_checks_are_rejected_atomically(): void
    {
        foreach (['positive', '1', 0, -1] as $assertions) {
            $result = app(AcceptanceEvidence::class)->read($this->fixture(assertions: $assertions), str_repeat('a', 64));
            self::assertSame([], $result['checks']);
            self::assertNotEmpty($result['problems']);
        }
        $check = [
            'id' => 'tenancy.switching',
            'status' => 'passed',
            'command' => 'fixture',
            'assertions' => 1,
        ];
        $result = app(AcceptanceEvidence::class)->read($this->fixture(['checks' => [$check, $check]]), str_repeat('a', 64));
        self::assertSame([], $result['checks']);
        self::assertNotEmpty($result['problems']);
    }

    public function test_future_evidence_and_duplicate_artifacts_are_rejected_without_partial_passes(): void
    {
        $result = app(AcceptanceEvidence::class)->read($this->fixture(['generated_at' => now()->addSecond()->toIso8601String()]), str_repeat('a', 64));
        self::assertSame([], $result['checks']);
        self::assertNotEmpty($result['problems']);
        $path = $this->fixture();
        $manifest = json_decode(file_get_contents(base_path($path)), true, 32, JSON_THROW_ON_ERROR);
        $manifest['artifacts'][] = $manifest['artifacts'][0];
        file_put_contents(base_path($path), json_encode($manifest, JSON_THROW_ON_ERROR));
        $result = app(AcceptanceEvidence::class)->read($path, str_repeat('a', 64));
        self::assertSame([], $result['checks']);
        self::assertNotEmpty($result['problems']);
    }

    private function fixture(array $overrides = [], mixed $assertions = 1): string
    {
        $directory = base_path('storage/test-reports/developer/acceptance');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $artifact = 'storage/test-reports/developer/acceptance/fixture-' . Str::uuid() . '.json';
        $data = [
            ...[
                'schema_version' => 1,
                'source_hash' => str_repeat('a', 64),
                'producer' => 'insure360-acceptance-runner.v1',
                'generated_at' => now()->toIso8601String(),
                'checks' => [[
                    'id' => 'tenancy.switching',
                    'status' => 'passed',
                    'command' => 'fixture command',
                    'assertions' => $assertions,
                ]],
            ],
            ...$overrides,
        ];
        file_put_contents(base_path($artifact), json_encode($data, JSON_THROW_ON_ERROR));
        $this->paths[] = base_path($artifact);
        $manifest = 'storage/test-reports/developer/acceptance/fixture-manifest-' . Str::uuid() . '.json';
        file_put_contents(base_path($manifest), json_encode([
            'schema_version' => 1,
            'source_hash' => str_repeat('a', 64),
            'artifacts' => [['path' => $artifact, 'sha256' => hash_file('sha256', base_path($artifact))]],
        ], JSON_THROW_ON_ERROR));
        $this->paths[] = base_path($manifest);

        return $manifest;
    }
}
