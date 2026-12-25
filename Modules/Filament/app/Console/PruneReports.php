<?php

declare(strict_types=1);

namespace Modules\Filament\Console;

use Illuminate\Console\Command;
use Modules\Filament\Reports\ReportCleanup;

class PruneReports extends Command
{
    protected $signature = 'reports:prune {--dry-run : Count expired reports without deleting files}';

    protected $description = 'Remove expired private reports from the current database and storage context';

    public function handle(ReportCleanup $cleanup): int
    {
        $this->info($cleanup->prune((bool) $this->option('dry-run')) . ' expired reports' . ($this->option('dry-run') ? ' eligible' : ' removed'));

        return self::SUCCESS;
    }
}
