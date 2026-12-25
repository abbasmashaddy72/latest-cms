<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface OperationalAlert
{
    /** Enqueue a minimal internal alert, without incident evidence or customer data. */
    public function enqueue(string $incidentKey, array $recipientIds, string $operationKey): bool;
}
