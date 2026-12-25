<?php

declare(strict_types=1);

namespace Modules\Security\Console;

use Illuminate\Console\Command;
use Modules\Security\Services\SecurityRetention;

class PruneSecurity extends Command
{
    protected $signature = 'security:prune {--tenant=} {--execute} {--reason=} {--limit=500}';

    protected $description = 'Count or prune scoped non-sensitive operational events; sensitive audit is protected';

    public function handle(): int
    {
        $limit = (string) $this->option('limit');

        if (! preg_match('/^[1-9][0-9]{0,3}$/D', $limit) || (int) $limit > 2000) {
            $this->error('Limit must be an integer from 1 to 2000.');

            return self::FAILURE;
        }
        $retention = app(SecurityRetention::class);
        $tenant = $this->option('tenant');
        $result = $this->option('execute') ? $retention->execute($tenant, (string) $this->option('reason'), (int) $limit) : $retention->preview($tenant);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
