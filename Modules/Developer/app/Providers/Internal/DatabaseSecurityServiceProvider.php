<?php

declare(strict_types=1);

namespace Modules\Developer\Providers\Internal;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\DiagnosticRecorder;
use Modules\Base\Diagnostics\DiagnosticPolicy;

class DatabaseSecurityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        DB::listen(function (QueryExecuted $query): void {
            if (app(DiagnosticPolicy::class)->enabled('base', 'database') && $query->time > (int) config('base.diagnostics.slow_query_ms', 1000)) {
                app(DiagnosticRecorder::class)->record('base', 'database', 'slow_query', app(ContextProvider::class)->current(), fn (): array => [
                    'connection' => $query->connectionName,
                    'duration_ms' => $query->time,
                    'query_hash' => hash_hmac('sha256', $query->sql, (string) config('app.key')),
                ]);
            }
        });
    }
}
