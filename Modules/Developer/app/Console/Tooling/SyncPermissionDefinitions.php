<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\Developer\Developer\PermissionInventory;
use Modules\Developer\Developer\SourceDiscovery;

/** Read-only drift check; generation is performed by IAM's Shield command. */
class SyncPermissionDefinitions extends Command
{
    protected $signature = 'infrastructure:permissions-inventory
        {--module= : Inspect only one module directory (e.g. HRM, InMotor)}
        {--write : Deprecated; permission configuration must be reviewed, never source-rewritten automatically}';

    protected $description = 'Audit resource, page, widget and custom capability references against the Shield module catalogue';

    public function handle(PermissionInventory $inventory, SourceDiscovery $sources, ModulePermissionCatalogue $catalogue): int
    {
        if ($this->option('write')) {
            $this->components->error('Automatic manifest rewriting has been removed. Review module.json surfaces/custom_permissions, then use permissions:generate.');

            return self::INVALID;
        }

        $missing = 0;
        $moduleName = $this->option('module');
        $defined = array_values(array_unique(array_merge(...array_map(
            fn (string $module): array => $catalogue->forModule($module),
            $catalogue->modules(),
        ))));

        foreach ($sources->modules() as $directory) {
            $name = basename($directory);

            if (filled($moduleName) && strcasecmp($moduleName, $name) !== 0) {
                continue;
            }

            $key = match ($name) {
                'InMotor' => 'motor',
                'InHealth' => 'health',
                'InLife' => 'life',
                'InSME' => 'sme',
                default => strtolower($name),
            };

            if (! in_array($key, $catalogue->modules(), true)) {
                continue;
            }

            $discovered = $inventory->scan($directory . '/app');
            $diff = array_values(array_diff($discovered, $defined));
            $missing += count($diff);

            foreach ($diff as $permission) {
                $this->warn("{$name}: unregistered permission [{$permission}]");
            }
        }

        if ($missing > 0) {
            $this->components->error("{$missing} permission references need review in their module.json surfaces/custom_permissions.");

            return self::FAILURE;
        }

        $this->components->info('All inspected permission references are present in the Shield module catalogue.');

        return self::SUCCESS;
    }
}
