<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\DTOs\AuditRecord;
use Modules\Developer\Models\ArchitectureScanRequest;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Models\ComplianceRun;
use Modules\Developer\Services\ArchitectureAnalyzer;
use Modules\Developer\Services\ComplianceRetention;
use Modules\Developer\Services\SourceIdentity;
use Modules\IAM\Models\CentralUser;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class ComplianceRetentionTest extends TestCase
{
    /** @var AuditEmitter&object{operations: array<string>} */
    private AuditEmitter $audit;

    protected function setUp(): void
    {
        parent::setUp();
        config(['activitylog.enabled' => false]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $actor = TestRecordSeeder::create(CentralUser::class, []);

        foreach (['view_architecture_compliance', 'manage_developer_retention'] as $permission) {
            $actor->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($actor, 'web');
        $this->app->instance(AuditEmitter::class, $this->audit = new class implements AuditEmitter
        {
            public array $operations = [];

            public function emit(AuditRecord $record): void
            {
                $this->operations[] = $record->operation;
            }
        });
    }

    public function test_preview_and_bounded_pruning_preserve_current_latest_and_review_evidence(): void
    {
        $eligible = $this->scanRecord(str_repeat('a', 64));
        $reviewed = $this->scanRecord(str_repeat('b', 64));
        $current = $this->scanRecord(app(SourceIdentity::class)->hash());
        $finding = ComplianceFinding::query()
            ->create([
                'fingerprint' => str_repeat('c', 64),
                'rule_id' => 'fixture',
                'category' => 'ownership',
                'severity' => 'ERROR',
                'module' => 'developer',
                'file' => 'fixture.php',
                'reason' => 'Fixture finding',
                'owner' => 'Developer',
                'status' => 'resolved',
                'first_seen_at' => now()->subDays(200),
                'last_seen_at' => now()->subDays(200),
                'source_hash' => $reviewed->source_hash,
            ]);
        $finding->getConnection()->table('compliance_reviews')->insert([
            'finding_id' => $finding->id,
            'developer_id' => auth('web')->id(),
            'status' => 'resolved',
            'reason' => 'Reviewed fixture history',
            'owner' => 'Developer',
            'source_hash' => $reviewed->source_hash,
            'created_at' => now()->subDays(200),
        ]);
        $latest = $this->scanRecord(str_repeat('d', 64));
        $service = app(ComplianceRetention::class);
        self::assertSame(1, $service->preview()['eligible_runs']);
        self::assertSame(4, ComplianceRun::query()->count());
        self::assertSame(1, $service->execute('Reviewed old compliance scan retention', 1)['runs']);
        self::assertFalse(ComplianceRun::query()->whereKey($eligible->id)->exists());

        foreach ([$reviewed, $current, $latest] as $protected) {
            self::assertTrue(ComplianceRun::query()->whereKey($protected->id)->exists());
        }
        self::assertSame(1, ComplianceFinding::query()->count());
        self::assertSame(1, $finding->getConnection()->table('compliance_reviews')->count());
        self::assertSame(['compliance_prune_requested', 'compliance_prune_completed'], $this->audit->operations);
    }

    public function test_pruning_preserves_reports_referenced_by_architecture_scan_requests(): void
    {
        $referenced = $this->scanRecord(str_repeat('a', 64));
        $eligible = $this->scanRecord(str_repeat('b', 64));
        $this->scanRecord(str_repeat('c', 64));
        $request = ArchitectureScanRequest::query()
            ->create([
                'requested_by' => auth('web')->id(),
                'status' => 'completed',
                'source_hash' => $referenced->source_hash,
                'analyzer_version' => ArchitectureAnalyzer::VERSION,
                'compliance_run_id' => $referenced->id,
            ]);
        $service = app(ComplianceRetention::class);

        self::assertSame(1, $service->preview()['eligible_runs']);
        self::assertSame(1, $service->execute('Preserve completed scan request report history', 10)['runs']);
        self::assertTrue(ComplianceRun::query()->whereKey($request->fresh()->compliance_run_id)->exists());
        self::assertFalse(ComplianceRun::query()->whereKey($eligible->id)->exists());
    }

    public function test_missing_audit_blocks_deletion(): void
    {
        $eligible = $this->scanRecord(str_repeat('a', 64));
        $this->scanRecord(str_repeat('b', 64));
        $this->app->instance(AuditEmitter::class, new class implements AuditEmitter
        {
            public function emit(AuditRecord $record): void
            {
                throw new RuntimeException('Fixture mandatory audit unavailable');
            }
        });

        try {
            app(ComplianceRetention::class)->execute('Reviewed old compliance scan retention', 1);
            self::fail('Missing audit allowed pruning');
        } catch (RuntimeException) {
            self::assertTrue(ComplianceRun::query()->whereKey($eligible->id)->exists());
        }
    }

    public function test_authority_is_rechecked_after_durable_intent(): void
    {
        $eligible = $this->scanRecord(str_repeat('a', 64));
        $this->scanRecord(str_repeat('b', 64));
        $this->app->instance(AuditEmitter::class, new class implements AuditEmitter
        {
            public function emit(AuditRecord $record): void
            {
                auth('web')->user()->revokePermissionTo('manage_developer_retention');
            }
        });

        try {
            app(ComplianceRetention::class)->execute('Reviewed old compliance scan retention', 1);
            self::fail('Revoked authority allowed pruning');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
            self::assertTrue(ComplianceRun::query()->whereKey($eligible->id)->exists());
        }
    }

    private function scanRecord(string $source): ComplianceRun
    {
        return ComplianceRun::query()
            ->create([
                'source_hash' => $source,
                'analyzer_version' => ArchitectureAnalyzer::VERSION,
                'report' => [],
                'created_at' => now()->subDays(200),
            ]);
    }
}
