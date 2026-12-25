<?php

declare(strict_types=1);

namespace Modules\Developer\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Modules\Base\Enums\QueueName;
use Modules\Developer\Models\ArchitectureScanRequest;
use Modules\Developer\Services\ArchitectureAnalyzer;
use Modules\Developer\Services\ComplianceStore;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Developer\Services\SourceIdentity;
use Modules\Tenant\Services\TenantContext;
use RuntimeException;
use Throwable;

/** Central, reauthorizing scan. A request never carries a serialized user or tenant. */
class RunArchitectureScan implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $requestId)
    {
        $this->onConnection('redis_long');
        $this->onQueue(QueueName::Long->value);
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('developer:architecture-source-scan'))
            ->shared()
            ->releaseAfter(60)
            ->expireAfter(660)];
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(): void
    {
        app(TenantContext::class)->central(function (): void {
            $request = ArchitectureScanRequest::query()->findOrFail($this->requestId);

            if ($request->status === 'completed') {
                return;
            }

            // Authenticate the originating actor afresh; revocation must block persistence.
            if (! auth('web')->onceUsingId($request->requested_by)) {
                $this->markFailure('operator_unavailable');

                throw new RuntimeException('The architecture scan operator is unavailable.');
            }

            try {
                app(DeveloperAccess::class)->authorize('manage_architecture_findings');
                $claimed = $request->getConnection()->transaction(function (): bool {
                    $current = ArchitectureScanRequest::query()
                        ->whereKey($this->requestId)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($current->status === 'completed' || ($current->status === 'running' && $current->claimed_until?->isFuture())) {
                        return false;
                    }

                    $current->update([
                        'status' => 'running',
                        'progress_stage' => 'fingerprinting',
                        'progress_percent' => 5,
                        'started_at' => now(),
                        'attempts' => $this->attempts(),
                        'failure_code' => null,
                        'claimed_until' => now()->addSeconds($this->timeout + 30),
                    ]);

                    return true;
                }, 3);

                if (! $claimed) {
                    return;
                }

                $sourceHash = app(SourceIdentity::class)->hash();

                // Legacy queued requests already contain a source hash. Newly
                // queued requests use a zero sentinel to avoid HTTP hashing.
                if (($request->source_hash !== str_repeat('0', 64) && $sourceHash !== $request->source_hash)
                    || $request->analyzer_version !== ArchitectureAnalyzer::VERSION) {
                    throw new RuntimeException('source_changed');
                }
                $this->progress('validating_evidence', 18, ['source_hash' => $sourceHash]);
                $report = app(ArchitectureAnalyzer::class)->run(
                    progress: fn (string $stage, int $percent) => $this->progress($stage, $percent),
                );
                $this->progress('persisting', 95);
                $request->getConnection()->transaction(function () use ($report): void {
                    $run = app(ComplianceStore::class)->save($report);
                    ArchitectureScanRequest::query()
                        ->whereKey($this->requestId)
                        ->update([
                            'status' => 'completed',
                            'progress_stage' => 'completed',
                            'progress_percent' => 100,
                            'compliance_run_id' => $run->getKey(),
                            'finished_at' => now(),
                            'claimed_until' => null,
                            'failure_code' => null,
                        ]);
                }, 3);
            } catch (Throwable $exception) {
                $this->markFailure($exception instanceof RuntimeException && $exception->getMessage() === 'source_changed' ? 'source_changed' : 'scan_or_authorization_failed');

                throw $exception;
            } finally {
                // Long-lived Horizon workers must not retain the operator for the next job.
                auth('web')->forgetUser();
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        app(TenantContext::class)->central(fn () => $this->markFailure('retries_exhausted', true));
    }

    /** Milestones are completed work, not a predicted time remaining. */
    private function progress(string $stage, int $percent, array $attributes = []): void
    {
        ArchitectureScanRequest::query()
            ->whereKey($this->requestId)
            ->where('status', 'running')
            ->update([
                'progress_stage' => $stage,
                'progress_percent' => max(0, min(99, $percent)),
                ...$attributes,
            ]);
    }

    private function markFailure(string $code, bool $terminal = false): void
    {
        ArchitectureScanRequest::query()
            ->whereKey($this->requestId)
            ->where('status', '!=', 'completed')
            ->update([
                'status' => $terminal || $this->attempts() >= $this->tries ? 'failed' : 'retrying',
                'progress_stage' => $terminal || $this->attempts() >= $this->tries ? 'failed' : 'retry_wait',
                'failure_code' => $code,
                'claimed_until' => null,
                'finished_at' => $terminal || $this->attempts() >= $this->tries ? now() : null,
            ]);
    }
}
