<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Developer\Models\IssueAnalysisRequest;
use Modules\Developer\Models\IssueDelivery;
use Modules\Developer\Services\IssueWorkflow;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Tenant\Services\TenantContext;

class RetryIssueWork extends Command
{
    protected $signature = 'developer:retry-issue-work {--limit=100 : Maximum records of each type to relay}';

    protected $description = 'Recover durable issue-analysis and notification dispatches without resending uncertain mail';

    public function handle(IssueWorkflow $workflow): int
    {
        return app(TenantContext::class)->central(function () use ($workflow): int {
            app(ModuleManager::class)->refreshCurrentContext();

            if (! app(ModuleAccess::class)->decide('developer')->allowed()) {
                return self::SUCCESS;
            }
            $limit = max(1, min(500, (int) $this->option('limit')));
            IssueAnalysisRequest::query()
                ->whereIn('status', ['running', 'retrying'])
                ->where(function ($query): void {
                    $query->where('claimed_until', '<', now())
                        ->orWhere(function ($query): void {
                            $query->whereNull('claimed_until')->where('updated_at', '<', now()->subMinutes(15));
                        });
                })
                ->where('attempts', '<', 3)
                ->update([
                    'status' => 'pending',
                    'claimed_until' => null,
                    'claim_token' => null,
                ]);
            IssueAnalysisRequest::query()
                ->whereIn('status', ['running', 'retrying'])
                ->where('attempts', '>=', 3)
                ->where('updated_at', '<', now()->subMinutes(15))
                ->update([
                    'status' => 'failed',
                    'active_key' => null,
                    'claim_token' => null,
                    'claimed_until' => null,
                    'finished_at' => now(),
                    'failure_code' => 'retries_exhausted',
                ]);
            IssueDelivery::query()
                ->where('status', 'sending')
                ->where('claimed_until', '<', now())
                ->update([
                    'status' => 'delivery_uncertain',
                    'claim_token' => null,
                    'claimed_until' => null,
                    'failure_code' => 'transport_outcome_requires_review',
                ]);
            $requests = IssueAnalysisRequest::query()
                ->where(function ($query): void {
                    $query->whereIn('status', ['pending', 'blocked'])
                        ->orWhere(function ($query): void {
                            $query->where('status', 'queued')->where('queued_at', '<', now()->subMinutes(15));
                        });
                })
                ->orderBy('updated_at')
                ->orderBy('id')
                ->limit($limit)
                ->pluck('id');

            foreach ($requests as $id) {
                $workflow->dispatchAnalysis((int) $id);
            }
            $deliveries = IssueDelivery::query()
                ->where(function ($query): void {
                    $query->whereIn('status', ['pending', 'blocked'])
                        ->orWhere(function ($query): void {
                            $query->where('status', 'queued')->where('queued_at', '<', now()->subMinutes(15));
                        });
                })
                ->orderBy('updated_at')
                ->orderBy('id')
                ->limit($limit)
                ->pluck('id');

            foreach ($deliveries as $id) {
                $workflow->dispatchEmail((int) $id);
            }
            $this->info('Issue work relay completed. Uncertain mail remains held for delivery review.');

            return self::SUCCESS;
        });
    }
}
