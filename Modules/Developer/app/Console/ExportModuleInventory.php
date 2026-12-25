<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Developer\Services\ModuleInventory;

class ExportModuleInventory extends Command
{
    protected $signature = 'developer:inventory {--output= : Internal JSON output path}';

    protected $description = 'Generate module, provider, route, permission, package and surface metadata from current source.';

    public function handle(ModuleInventory $inventory): int
    {
        $json = json_encode($inventory->snapshot(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $path = $this->option('output');

        if ($path) {
            abort_unless(! str_contains((string) $path, '..') && ! str_contains((string) $path, 'public/'), 422);

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }
            abort_unless(file_put_contents($path, $json . PHP_EOL, LOCK_EX) !== false, 500);
        } else {
            $this->line($json);
        }

        return self::SUCCESS;
    }
}
