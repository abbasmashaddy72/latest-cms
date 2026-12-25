<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Developer\Services\RequirementCoverage;
use Tests\TestCase;

class RequirementCoverageTest extends TestCase
{
    public function test_missing_original_ids_and_stale_verified_rows_cannot_pass(): void
    {
        $root = sys_get_temp_dir() . '/insure360-requirement-' . Str::uuid();
        File::ensureDirectoryExists($root . '/docs/execution/authority');
        File::ensureDirectoryExists($root . '/evidence');
        File::put($root . '/docs/execution/authority/PHASE_01_Base_and_Shared_Architecture_Foundation.md', "# Fixture authority\n\n## R-001. Owned fixture requirement\n\nVerify only disposable fixture evidence.\n");
        File::put($root . '/evidence/fixture.json', json_encode(['fixture' => true], JSON_THROW_ON_ERROR));

        try {
            $service = app(RequirementCoverage::class);
            $row = [
                'key' => 'fixture:R-001',
                'id' => 'R-001',
                'owner' => 'Base',
                'active_phase' => '01',
                'source' => 'docs/execution/authority/PHASE_01_Base_and_Shared_Architecture_Foundation.md',
                'status' => 'VERIFIED',
                'source_hash' => str_repeat('b', 64),
                'verification' => ['fixture'],
                'evidence_path' => 'evidence/fixture.json',
            ];
            $bad = $service->inspect(['requirements' => [$row]], str_repeat('a', 64), $root);
            self::assertContains('AC-COVERAGE-R-001', array_column($bad['findings'], 'rule_id'));
            self::assertContains('AC-COVERAGE-R-200', array_column($bad['findings'], 'rule_id'));
            $row['source_hash'] = str_repeat('a', 64);
            $good = $service->inspect(['requirements' => [$row]], str_repeat('a', 64), $root);
            self::assertNotContains('AC-COVERAGE-R-001', array_column($good['findings'], 'rule_id'));
            self::assertSame(1, $good['current_verified_count']);
            $row['status'] = 'IN PROGRESS';
            self::assertContains('AC-COVERAGE-INCOMPLETE-01', array_column($service->inspect(['requirements' => [$row]], str_repeat('a', 64), $root)['findings'], 'rule_id'));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_coverage_index_and_unexplained_supersession_are_rejected(): void
    {
        $root = sys_get_temp_dir() . '/insure360-requirement-' . Str::uuid();
        File::ensureDirectoryExists($root . '/docs/execution/authority');
        File::put($root . '/docs/execution/authority/PHASE_01_Base_and_Shared_Architecture_Foundation.md', "# Fixture authority\n\n## R-001. Owned fixture requirement\n");

        try {
            $row = [
                'key' => 'fixture:R-001',
                'id' => 'R-001',
                'owner' => 'Base',
                'active_phase' => '01',
                'source' => 'docs/execution/authority/REQUIREMENT_COVERAGE.md',
                'status' => 'SUPERSEDED',
            ];
            $bad = app(RequirementCoverage::class)->inspect(['requirements' => [$row]], str_repeat('a', 64), $root);
            self::assertContains('AC-COVERAGE-R-001', array_column($bad['findings'], 'rule_id'));
            $row['source'] = 'docs/execution/authority/PHASE_01_Base_and_Shared_Architecture_Foundation.md';
            $row['replacement'] = 'Current Base neutral diagnostic/tooling contract';
            $good = app(RequirementCoverage::class)->inspect(['requirements' => [$row]], str_repeat('a', 64), $root);
            self::assertNotContains('AC-COVERAGE-R-001', array_column($good['findings'], 'rule_id'));
        } finally {
            File::deleteDirectory($root);
        }
    }
}
