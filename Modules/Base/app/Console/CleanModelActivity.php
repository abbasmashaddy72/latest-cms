<?php

declare(strict_types=1);

namespace Modules\Base\Console;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;

class CleanModelActivity extends Command
{
    use ConfirmableTrait;

    protected $signature = 'activitylog:clean {log?} {--days= : Retain this many days} {--dry-run : Count only} {--force : Allow production operation}';

    protected $description = 'Prune optional model activity while retaining immutable mandatory audits';

    public function handle(SettingsContextResolver $contexts): int
    {
        $days = $this->option('days') ?? config('activitylog.clean_after_days', 365);

        if (filter_var($days, FILTER_VALIDATE_INT) === false || (int) $days < 1) {
            $this->error('A positive integer retention window is required.');

            return self::FAILURE;
        }

        if (! $this->option('dry-run') && ! $this->confirmToProceed()) {
            return self::FAILURE;
        }
        $connection = $contexts->resolve(SettingsScope::Both)->connection;
        $query = DB::connection($connection)
            ->table('activity_log')
            ->whereNull('idempotency_key')
            ->where('created_at', '<', now()->subDays((int) $days));

        if ($this->argument('log') !== null) {
            $query->where('log_name', $this->argument('log'));
        }
        $count = $this->option('dry-run') ? $query->count() : $query->delete();
        $this->info(($this->option('dry-run') ? 'Would prune ' : 'Pruned ') . $count . ' optional activity records; mandatory audits retained.');

        return self::SUCCESS;
    }
}
