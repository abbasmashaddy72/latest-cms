<?php

declare(strict_types=1);

namespace Modules\Developer\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Context;
use Modules\Base\Enums\QueueName;
use Modules\Developer\Models\IssueDelivery;
use Modules\Developer\Services\IssueEmails;
use Modules\Tenant\Services\ModuleManager;
use Modules\Tenant\Services\TenantContext;
use Throwable;

class SendIssueEmail implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $deliveryId)
    {
        $this->onConnection('central_developer');
        $this->onQueue(QueueName::Notifications->value);
    }

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(IssueEmails $emails): void
    {
        app(TenantContext::class)->central(function () use ($emails): void {
            auth()->forgetGuards();
            app(ModuleManager::class)->refreshCurrentContext();
            $previous = Context::get('developer_issue_pipeline');
            Context::add('developer_issue_pipeline', true);

            try {
                $emails->send($this->deliveryId);
            } finally {
                $previous === null ? Context::forget('developer_issue_pipeline') : Context::add('developer_issue_pipeline', $previous);
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        app(TenantContext::class)->central(function (): void {
            IssueDelivery::query()
                ->whereKey($this->deliveryId)
                ->whereIn('status', ['pending', 'queued', 'blocked', 'sending'])
                ->update([
                    'status' => 'delivery_uncertain',
                    'claim_token' => null,
                    'claimed_until' => null,
                    'failure_code' => 'delivery_requires_review',
                ]);
        });
    }
}
