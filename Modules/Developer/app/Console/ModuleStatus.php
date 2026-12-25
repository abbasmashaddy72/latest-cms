<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Base\Modules\ModuleRegistry;

class ModuleStatus extends Command
{
    protected $signature = 'developer:status';

    protected $description = 'Report registered module infrastructure metadata';

    public function handle(ModuleRegistry $registry): int
    {
        $definition = $registry->get('developer');
        $this->line($definition->key . ' ' . $definition->version);

        return self::SUCCESS;
    }
}
