<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Services\ArchitectureAnalyzer;
use Modules\Developer\Services\ComplianceReport;
use Modules\Developer\Services\ComplianceStore;
use Modules\Developer\Services\SourceIdentity;
use Modules\IAM\Models\CentralUser;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class ComplianceStoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('testing', app()->environment());
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        config(['activitylog.enabled' => false]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $actor->givePermissionTo(Permission::findOrCreate('manage_architecture_findings', 'web'));
        $this->actingAs($actor, 'web');
        $this->app->instance(SensitiveOperationAudit::class, new class implements SensitiveOperationAudit
        {
            public function before(string $operation, mixed $subject, array $changes = []): string
            {
                return 'fixture-receipt';
            }

            public function completed(string $operation, mixed $subject, string $receipt): void {}
        });
    }

    public function test_resolved_reappearance_and_expired_exception_reopen(): void
    {
        $report = $this->report();
        $store = app(ComplianceStore::class);
        $store->save($report);
        $finding = ComplianceFinding::query()->firstOrFail();
        $finding->update(['status' => 'resolved']);
        $store->save($report);
        self::assertSame('regression', $finding->fresh()->status);
        $finding->update(['status' => 'accepted_exception', 'exception_expires_at' => now()->subMinute()]);
        $store->save($report);
        self::assertSame('open', $finding->fresh()->status);
    }

    public function test_valid_review_is_validated_before_its_persisted_reason_is_redacted(): void
    {
        $store = app(ComplianceStore::class);
        $store->save($this->report());
        $finding = ComplianceFinding::query()->firstOrFail();
        $store->transition($finding, 'acknowledged', 'Reviewed disposable fixture evidence', 'Developer');

        self::assertSame('acknowledged', $finding->fresh()->status);
        self::assertSame('[redacted]', $finding->getConnection()
            ->table('compliance_reviews')
            ->where('finding_id', $finding->id)
            ->sole()->reason);
    }

    public function test_stale_review_and_present_finding_resolution_are_denied(): void
    {
        $store = app(ComplianceStore::class);
        $store->save($this->report());
        $finding = ComplianceFinding::query()->firstOrFail();
        $finding->newQuery()->whereKey($finding->id)->update(['status' => 'in_progress']);

        try {
            $store->transition($finding, 'acknowledged', 'Reviewed finding with stale state', 'Developer');
            self::fail('Stale review was accepted.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }

        try {
            $store->transition($finding->fresh(), 'resolved', 'Attempted unverified finding closure', 'Developer');
            self::fail('Present finding was resolved.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
    }

    public function test_critical_exception_and_revoked_operator_are_denied(): void
    {
        $store = app(ComplianceStore::class);
        $store->save($this->report('CRITICAL'));
        $finding = ComplianceFinding::query()->firstOrFail();

        try {
            $store->transition($finding, 'accepted_exception', 'Attempted critical finding exception', 'Developer', now()->addDay()->toIso8601String());
            self::fail('Critical exception was accepted.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
        }
        auth('web')->user()->revokePermissionTo('manage_architecture_findings');

        try {
            $store->transition($finding, 'acknowledged', 'Review after current authority revoked', 'Developer');
            self::fail('Revoked operator was accepted.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
        self::assertSame('open', $finding->fresh()->status);
        self::assertSame(0, $finding->getConnection()->table('compliance_reviews')->count());
    }

    private function report(string $severity = 'WARNING'): array
    {
        return app(ComplianceReport::class)->summarize([
            'analyzer_version' => ArchitectureAnalyzer::VERSION,
            'source_hash' => app(SourceIdentity::class)->hash(),
            'generated_at' => now()->toIso8601String(),
            'categories' => ['ownership' => ['status' => 'static_checked']],
            'findings' => [ComplianceReport::finding('fixture', 'ownership', $severity, 'developer', 'fixture.php', 'Fixture finding')],
        ]);
    }
}
