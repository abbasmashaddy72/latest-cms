<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Modules\Tenant\Services\TenantContext;

class SchedulerHeartbeat extends Command
{
    protected $signature = 'developer:scheduler-heartbeat';

    protected $description = 'Record a shared central scheduler heartbeat without running provider work.';

    public function handle(): int
    {
        app(TenantContext::class)->central(fn () => Cache::put('developer:scheduler:heartbeat', ['at' => now()->toIso8601String(), 'release' => config('custom.version', 'unknown')], now()->addMinutes(5)));

        return self::SUCCESS;
    }
}
