<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface JobContext
{
    public function capture(bool $allowCentral = false): ?string;

    public function run(?string $tenantId, string $module, callable $operation, bool $skipUnavailable = false, ?string $jobClass = null): mixed;
}
