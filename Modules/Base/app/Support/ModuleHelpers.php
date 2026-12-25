<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Modules\Base\Diagnostics\Diagnostics;

class ModuleHelpers
{
    private static int $cacheDuration = 3600;

    private static string $cachePrefix = 'module_helpers_';

    private static string $cacheTag = 'module_helpers';

    public static function clearCache(): void
    {
        try {
            if (self::supportsTag()) {
                Cache::tags([self::$cacheTag])
                    ->flush();

                return;
            }
            Cache::forget(self::$cachePrefix . 'active_modules');
            Cache::forget(self::$cachePrefix . 'all_module_paths');

            foreach (self::getAllModulePaths() as $modulePath) {
                Cache::forget(self::$cachePrefix . 'module_models_' . strtolower(basename($modulePath)));
            }
        } catch (Exception $e) {
            Diagnostics::failure('base', 'error.clearing.module.helper.caches', $e);
        }
    }

    public static function clearModuleCache(string $moduleName): void
    {
        try {
            if (self::supportsTag()) {
                Cache::tags([self::$cacheTag])
                    ->flush();

                return;
            }
            Cache::forget(self::$cachePrefix . 'module_models_' . strtolower($moduleName));
            Cache::forget(self::$cachePrefix . 'active_modules');
            Cache::forget(self::$cachePrefix . 'all_module_paths');
        } catch (Exception $e) {
            Diagnostics::failure('base', 'error.clearing.cache.for.module', $e);
        }
    }

    public static function getActiveModules(): array
    {
        return self::getCache()
            ->remember(self::$cachePrefix . 'active_modules', self::$cacheDuration, function (): array {
                try {
                    $moduleStatuses = json_decode(File::get(base_path('modules_statuses.json')), true, 512, JSON_THROW_ON_ERROR);

                    return array_keys(array_filter($moduleStatuses, static fn ($status): bool => $status === true));
                } catch (Exception $e) {
                    Diagnostics::failure('base', 'error.reading.modules.statuses.json', $e);

                    return [];
                }
            });
    }

    public static function getAllModulePaths(): array
    {
        return self::getCache()
            ->remember(self::$cachePrefix . 'all_module_paths', self::$cacheDuration, function (): array {
                try {
                    if (! File::isDirectory(base_path('Modules'))) {
                        return [];
                    }

                    return File::directories(base_path('Modules'));
                } catch (Exception $e) {
                    Diagnostics::failure('base', 'error.reading.modules.directory', $e);

                    return [];
                }
            });
    }

    public static function getModuleModels(string $moduleName): array
    {
        $cacheKey = self::$cachePrefix . 'module_models_' . strtolower($moduleName);

        return self::getCache()
            ->remember(
                $cacheKey,
                self::$cacheDuration,
                function () use ($moduleName): array {
                    try {
                        $modelsPath = module_path($moduleName, 'app/Models');

                        if (! File::isDirectory($modelsPath)) {
                            return [];
                        }

                        return collect(File::allFiles($modelsPath))
                            ->filter(fn ($file): bool => $file->getExtension() === 'php')
                            ->map(function ($file) use ($moduleName): string {
                                $relativePath = str_replace([
                                    DIRECTORY_SEPARATOR,
                                    '.php',
                                ], [
                                    '\\',
                                    '',
                                ], $file->getRelativePathname());

                                return "Modules\\{$moduleName}\\Models\\{$relativePath}";
                            })->values()
                            ->all();
                    } catch (Exception $e) {
                        Diagnostics::failure('base', 'error.reading.models.for.module', $e);

                        return [];
                    }
                }
            );
    }

    private static function getCache()
    {
        return self::supportsTag() ? Cache::tags([self::$cacheTag]) : Cache::driver();
    }

    private static function supportsTag(): bool
    {
        return in_array(config('cache.default'), [
            'redis',
            'memcached',
        ], true);
    }
}
