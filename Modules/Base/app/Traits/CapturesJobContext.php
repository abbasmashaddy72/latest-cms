<?php

declare(strict_types=1);

namespace Modules\Base\Traits;

use Modules\Base\Contracts\JobContext;

trait CapturesJobContext
{
    public readonly ?string $tenantId;

    protected function captureTenantIdentifier(bool $allowCentral = false): ?string
    {
        return app(JobContext::class)->capture($allowCentral);
    }

    protected function runInCapturedContext(string $module, callable $operation): mixed
    {
        return $this->withCapturedContext($module, $operation, false);
    }

    protected function runFailureInCapturedContext(string $module, callable $operation): mixed
    {
        return $this->withCapturedContext($module, $operation, true);
    }

    private function withCapturedContext(string $module, callable $operation, bool $skipUnavailable): mixed
    {
        abort_unless(array_key_exists('tenantId', get_object_vars($this)), 403, 'Legacy tenant job must be recreated with a captured context.');

        return app(JobContext::class)->run($this->tenantId, $module, $operation, $skipUnavailable, static::class);
    }
}
