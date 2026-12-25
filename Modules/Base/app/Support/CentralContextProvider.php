<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Illuminate\Support\Facades\Context;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\DTOs\ExecutionContext;

class CentralContextProvider implements ContextProvider
{
    public function current(): ExecutionContext
    {
        $requestId = Context::get('request_id') ?? (app()->runningInConsole() ? null : request()->attributes->get('request_id'));

        return new ExecutionContext(requestId: $requestId, jobId: Context::get('job_id'), correlationId: Context::get('correlation_id') ?? $requestId, release: (string) config('custom.version', 'unknown'));
    }
}
