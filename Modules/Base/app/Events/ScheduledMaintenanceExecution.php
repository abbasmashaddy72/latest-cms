<?php

declare(strict_types=1);

namespace Modules\Base\Events;

readonly class ScheduledMaintenanceExecution
{
    public function __construct(public string $id, public string $command, public string $module, public ?string $tenantId, public string $status, public int $durationMs, public ?int $exitCode = null, public ?string $failureType = null) {}
}
