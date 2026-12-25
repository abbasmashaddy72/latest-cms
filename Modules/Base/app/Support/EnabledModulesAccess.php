<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\DTOs\AccessDecision;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;

class EnabledModulesAccess implements ModuleAccess
{
    public function decide(string $module, ?ExecutionContext $context = null): AccessDecision
    {
        $registry = app(ModuleRegistry::class);
        $loader = new ManifestLoader(base_path('Modules'));
        $enabled = $loader->enabled((string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')), $registry);

        return in_array($module, $enabled, true)
            ? new AccessDecision($module, 'allowed', 'single_db_enabled')
            : new AccessDecision($module, 'unavailable', 'module_disabled');
    }
}
