<?php

declare(strict_types=1);

namespace Modules\Security\Console;

use Illuminate\Console\Command;
use Modules\Base\Modules\ModuleRegistry;

class ModuleStatus extends Command
{
    protected $signature = 'security:status';

    protected $description = 'Report registered module infrastructure metadata';

    public function handle(ModuleRegistry $registry): int
    {
        $definition = $registry->get('security');
        $this->line($definition->key . ' ' . $definition->version);

        return self::SUCCESS;
    }
}
