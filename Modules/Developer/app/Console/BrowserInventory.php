<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Developer\Services\BrowserTestInventory;

class BrowserInventory extends Command
{
    protected $signature = 'browser:inventory {--json : Print the browser automation inventory as JSON}';

    protected $description = 'Export registered panels, GET route ownership and the validated module dependency order.';

    public function handle(BrowserTestInventory $inventory): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Browser inventory is available only in local or testing environments.');

            return self::FAILURE;
        }
        $this->line(json_encode($inventory->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
