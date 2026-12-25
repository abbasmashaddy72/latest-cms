<?php

declare(strict_types=1);

namespace Modules\Filament\Support;

use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Modules\ModuleRegistry;

/**
 * Independently enforce the model owner's live module availability.
 * Import/export contributor registration is not a substitute for this gate.
 */
final class ModelModuleAccess
{
    public function authorize(string $model): void
    {
        foreach (app(ModuleRegistry::class)->all() as $module) {
            if (! str_starts_with($model, 'Modules\\' . $module->moduleName . '\\')) {
                continue;
            }

            abort_unless(
                app(ModuleAccess::class)->decide($module->key, app(ContextProvider::class)->current())->allowed(),
                403,
            );

            return;
        }
    }
}
