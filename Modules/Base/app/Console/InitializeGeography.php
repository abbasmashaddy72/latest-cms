<?php

declare(strict_types=1);

namespace Modules\Base\Console;

use Illuminate\Console\Command;
use Modules\Base\Geography\GeographySchema;
use Throwable;

class InitializeGeography extends Command
{
    protected $signature = 'base:geography:init {--seed : Deprecated compatibility flag; the snapshot is already populated}';

    protected $description = 'Validate the configured shared SQLite geographic snapshot without migrations or seeders.';

    public function handle(): int
    {
        try {
            $counts = GeographySchema::validate();
            $this->table(['Reference table', 'Records'], collect($counts)
                ->map(fn (int $count, string $table): array => [$table, $count])
                ->values()
                ->all());

            if ($this->option('seed')) {
                $this->comment('World import is retired. The existing SQLite snapshot is used directly.');
            }

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
