<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\DTOs\AuditRecord;
use Modules\Developer\Models\Issue;
use Modules\Developer\Services\DiagnosticRetention;
use RuntimeException;
use Tests\TestCase;

class DiagnosticRetentionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }

    public function test_audit_failure_prevents_deletion(): void
    {
        $issue = $this->issue('fixed', 'error', 150);
        $this->app->instance(AuditEmitter::class, new class implements AuditEmitter
        {
            public function emit(AuditRecord $record): void
            {
                throw new RuntimeException('Fixture audit unavailable.');
            }
        });

        try {
            app(DiagnosticRetention::class)->execute('Reviewed diagnostic retention fixture', 500);
            self::fail('Missing audit did not block deletion.');
        } catch (RuntimeException) {
            self::assertTrue(Issue::query()->whereKey($issue->id)->exists());
        }
    }

    public function test_preview_is_read_only_and_bounded_execution_preserves_open_failures(): void
    {
        $open = $this->issue('open', 'critical', 150);
        $openDebug = $this->issue('open', 'debug', 150);
        $fixed = $this->issue('fixed', 'error', 150);
        $performance = $this->issue('ignored', 'warning', 40, 'performance');
        $recent = $this->issue('fixed', 'error', 2);
        $audit = new class implements AuditEmitter
        {
            public array $operations = [];

            public function emit(AuditRecord $record): void
            {
                $this->operations[] = $record->operation;
            }
        };
        $this->app->instance(AuditEmitter::class, $audit);
        $service = app(DiagnosticRetention::class);
        self::assertSame(2, $service->preview()['issues']);
        self::assertSame(5, Issue::query()->count());
        self::assertSame(1, $service->execute('Reviewed diagnostic retention fixture', 1)['issues']);
        self::assertSame(4, Issue::query()->count());
        self::assertTrue(Issue::query()->whereKey($open->id)->exists());
        self::assertTrue(Issue::query()->whereKey($openDebug->id)->exists());
        self::assertTrue(Issue::query()->whereKey($recent->id)->exists());
        self::assertSame(['diagnostics_prune_requested', 'diagnostics_prune_completed'], $audit->operations);
    }

    public function test_pruning_old_resolved_occurrences_preserves_newest_and_open_history(): void
    {
        $resolved = $this->issue('fixed', 'error', 2);
        $open = $this->issue('open', 'error', 150);
        $database = $resolved->getConnection();

        foreach ([
            [$resolved->id, 120],
            [$resolved->id, 2],
            // A backfilled older event has a higher id but is not the newest by time.
            [$resolved->id, 150],
            [$open->id, 120],
        ] as [$issueId, $days]) {
            $database->table('issue_occurrences')->insert([
                'developer_issue_id' => $issueId,
                'release' => 'fixture',
                'metadata' => '{}',
                'created_at' => now()->subDays($days),
            ]);
        }
        $audit = new class implements AuditEmitter
        {
            public function emit(AuditRecord $record): void {}
        };
        $this->app->instance(AuditEmitter::class, $audit);
        $service = app(DiagnosticRetention::class);
        self::assertSame(2, $service->preview()['occurrences']);
        self::assertSame(2, $service->execute('Reviewed occurrence retention fixture', 2)['occurrences']);
        self::assertSame(1, $database->table('issue_occurrences')->where('developer_issue_id', $resolved->id)->count());
        self::assertTrue($database->table('issue_occurrences')->where('developer_issue_id', $resolved->id)->whereDate('created_at', now()->subDays(2)->toDateString())->exists());
        self::assertSame(1, $database->table('issue_occurrences')->where('developer_issue_id', $open->id)->count());
    }

    private function issue(string $status, string $severity, int $days, string $kind = 'exception'): Issue
    {
        return Issue::query()
            ->create([
                'fingerprint' => hash('sha256', $status . $severity . $days . $kind),
                'status' => $status,
                'severity' => $severity,
                'kind' => $kind,
                'module' => 'developer',
                'release' => 'fixture',
                'operation' => 'fixture',
                'evidence' => [],
                'first_seen_at' => now()->subDays($days),
                'last_seen_at' => now()->subDays($days),
            ]);
    }
}
