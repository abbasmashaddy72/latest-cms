<?php

declare(strict_types=1);

namespace Modules\Developer\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Context;
use Modules\Base\Enums\QueueName;
use Modules\Developer\Models\IssueAnalysisRequest;
use Modules\Developer\Services\IssueWorkflow;
use Modules\Tenant\Services\ModuleManager;
use Modules\Tenant\Services\TenantContext;
use Throwable;

class AnalyzeIssue implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 90;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $requestId)
    {
        $this->onConnection('central_developer');
        $this->onQueue(QueueName::AI->value);
    }

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(IssueWorkflow $workflow): void
    {
        app(TenantContext::class)->central(function () use ($workflow): void {
            auth()->forgetGuards();
            auth()->shouldUse('web');
            app(ModuleManager::class)->refreshCurrentContext();
            $previous = Context::get('developer_issue_pipeline');
            Context::add('developer_issue_pipeline', true);

            try {
                $workflow->analyze($this->requestId);
            } finally {
                $previous === null ? Context::forget('developer_issue_pipeline') : Context::add('developer_issue_pipeline', $previous);
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        app(TenantContext::class)->central(function (): void {
            IssueAnalysisRequest::query()
                ->whereKey($this->requestId)
                ->where('status', 'retrying')
                ->where('attempts', '>=', 3)
                ->update([
                    'status' => 'failed',
                    'active_key' => null,
                    'claim_token' => null,
                    'claimed_until' => null,
                    'finished_at' => now(),
                    'failure_code' => 'retries_exhausted',
                ]);
        });
    }
}
