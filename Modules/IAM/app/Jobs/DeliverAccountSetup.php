<?php

declare(strict_types=1);

namespace Modules\IAM\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Base\Enums\QueueName;
use Modules\IAM\Services\AccountSetupDelivery;
use Modules\Tenant\Jobs\Concerns\CapturesTenantJobContext;

class DeliverAccountSetup implements ShouldQueue
{
    use CapturesTenantJobContext;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly string $intentId)
    {
        $this->tenantId = $this->captureTenantIdentifier();
        $this->onQueue(QueueName::Mail->value)->afterCommit();
    }

    public function handle(AccountSetupDelivery $service): void
    {
        $this->runInCapturedContext('iam', fn () => $service->relay($this->intentId));
    }
}
