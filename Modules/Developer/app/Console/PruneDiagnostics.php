<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Developer\Services\DiagnosticRetention;
use Modules\Tenant\Services\TenantContext;

class PruneDiagnostics extends Command
{
    protected $signature = 'developer:prune {--execute : Apply configured retention after reviewing counts} {--reason=} {--limit=500}';

    protected $description = 'Preview or prune debug and resolved diagnostics; open incidents and security audit are protected.';

    public function handle(): int
    {
        abort_if(tenancy()->initialized, 403);

        return app(TenantContext::class)->central(function (): int {
            $retention = app(DiagnosticRetention::class);
            $input = validator(['limit' => $this->option('limit')], ['limit' => 'required|integer|min:1|max:2000'])->validate();
            $result = $this->option('execute') ? $retention->execute((string) $this->option('reason'), (int) $input['limit']) : $retention->preview();
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        });
    }
}
