<?php

declare(strict_types=1);

// translation-check-ignore

namespace Modules\Base\Support;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Base\Diagnostics\Diagnostics;
use ReflectionMethod;
use Throwable;

class ModelHelpers
{
    private static int $cacheDuration = 3600;

    private static string $cachePrefix = 'model_helpers_';

    private static string $cacheTag = 'model_helpers';

    private static string $cacheVersionKey = 'model_helpers_cache_version';

    public static function clearCache(): void
    {
        try {
            if (self::supportsTag()) {
                Cache::tags([self::$cacheTag])
                    ->flush();
            }
            self::bumpCacheVersion();
        } catch (Throwable $e) {
            Diagnostics::failure('base', 'error.clearing.model.helper.caches', $e);
        }
    }

    public static function clearModelCache(string $modelClass): void
    {
        try {
            self::bumpCacheVersion();
        } catch (Throwable $e) {
            Diagnostics::failure('base', 'error.clearing.cache.for.model', $e);
        }
    }

    public static function getAllModelClasses(array $excludedModules = [], array $excludedModels = [], array $includedModels = []): array
    {
        $cacheKey = self::cacheKey('all_classes_' . md5(serialize([
            $excludedModules,
            $excludedModels,
            $includedModels,
        ])));

        return self::getCache()
            ->remember(
                $cacheKey,
                self::$cacheDuration,
                function () use ($excludedModules, $excludedModels, $includedModels) {
                    try {
                        $appModels = self::getAppModels($excludedModels, $includedModels);
                        $moduleModels = self::getModuleModels($excludedModules, $excludedModels, $includedModels);

                        return collect($appModels)
                            ->merge($moduleModels)
                            ->sort()
                            ->mapWithKeys(fn ($class) => [$class => class_basename($class)])
                            ->toArray();
                    } catch (Exception $e) {
                        Diagnostics::failure('base', 'error.getting.all.model.classes', $e);

                        return [];
                    }
                }
            );
    }

    public static function getCastSuggestions(string $modelClass, ?string $field): array
    {
        if (! $field || ! class_exists($modelClass)) {
            return [];
        }
        $cacheKey = self::cacheKey('cast_suggestions_' . md5($modelClass . '_' . $field));

        return self::getCache()
            ->remember(
                $cacheKey,
                self::$cacheDuration,
                function () use ($modelClass, $field) {
                    try {
                        $cast = self::resolveFieldCast($modelClass, $field);

                        return match ($cast) {
                            'boolean' => [
                                'true' => 'true',
                                'false' => 'false',
                                '1' => '1',
                                '0' => '0',
                            ],
                            'date', 'datetime' => [
                                now()->toDateString() => now()->toDateString(),
                                now()->addDay()->toDateString() => now()->addDay()->toDateString(),
                                now()->subDay()->toDateString() => now()->subDay()->toDateString(),
                            ],
                            'array', 'json' => ['item1, item2, item3' => 'item1, item2, item3'],
                            default => [],
                        };
                    } catch (Throwable $e) {
                        Diagnostics::failure('base', 'error.getting.cast.suggestions.for', $e);

                        return [];
                    }
                }
            );
    }

    public static function getFormatOptionsForCast(string $cast): array
    {
        $normalizedCast = fn (string $cast) => match (true) {
            str_starts_with($cast, 'date:') => 'date',
            str_starts_with($cast, 'datetime:') => 'datetime',
            str_starts_with($cast, 'decimal:'), str_starts_with($cast, 'float:'), str_starts_with($cast, 'double:') => 'decimal',
            default => $cast,
        };

        return match ($normalizedCast($cast)) {
            'date' => [
                'Y-m-d' => 'YYYY-MM-DD (2025-01-31)',
                'd/m/Y' => 'DD/MM/YYYY (31/01/2025)',
                'd M Y' => 'Pretty (31 Jan 2025)',
                'M j, Y' => 'Long (Jan 1, 2025)',
                'Y-m-d H:i' => '24-Hour (2025-01-31 13:45)',
                'd-m-Y h:i A' => '12-Hour (31-01-2025 01:45 PM)',
                'relative' => 'Relative Time (e.g., 3 hours ago)',
                'start_of_day' => 'Start of Day (00:00)',
                'end_of_day' => 'End of Day (23:59)',
            ],
            'datetime' => [
                'Y-m-d H:i' => '24-Hour (YYYY-MM-DD HH:MM)',
                'd-m-Y h:i A' => '12-Hour (DD-MM-YYYY hh:mm AM/PM)',
                'd M Y, h:i A' => 'Pretty: 01 Jan 2025, 2:30 PM',
                'relative' => 'Relative (e.g., 3 hours ago)',
            ],
            'boolean' => [
                'yes_no' => 'Yes / No',
                'true_false' => 'True / False',
                '1_0' => '1 / 0',
                'checkmark' => '✔️ / ❌',
            ],
            'int', 'integer', 'float', 'double', 'decimal' => [
                'raw' => 'Raw Number',
                'number' => 'Formatted Number (1,000.00)',
                'currency' => 'Currency (₹1,000.00)',
                'percentage' => 'Percentage (85%)',
                'round' => 'Rounded Integer',
            ],
            'array', 'json' => [
                'csv' => 'Comma Separated (item1, item2)',
                'newline' => 'Each on New Line',
                'json' => 'JSON String',
                'count' => 'Item Count (e.g., 3 items)',
            ],
            'string' => [
                'ucwords' => 'Title Case',
                'upper' => 'UPPERCASE',
                'lower' => 'lowercase',
                'slug' => 'Slug (e.g. hello world → hello-world)',
                'truncate_50' => 'Truncate (50 chars)',
            ],
            'enum' => [
                'label' => 'Enum Label (getLabel())',
                'value' => 'Enum Value',
                'slug' => 'Slugified Label (e.g., active → active)',
            ],
            default => ['string' => 'As Text'],
        };
    }

    public static function getLastRecord($model, string $columnName, ?string $formattedDate = null, string $prefix = '')
    {
        try {
            $query = $model::query()->orderByDesc('id');

            if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
                $query->withTrashed();
            }

            if ($formattedDate) {
                $query->where($columnName, 'like', "{$prefix}-{$formattedDate}-%");
            }

            return $query->first();
        } catch (Throwable $e) {
            Diagnostics::failure('base', 'error.getting.last.record.for.model', $e);

            return null;
        }
    }

    public static function getModelFieldSuggestions(?string $modelClass): array
    {
        if (! $modelClass || ! class_exists($modelClass)) {
            return [];
        }
        $cacheKey = self::cacheKey('field_suggestions_' . md5($modelClass));

        return self::getCache()
            ->remember(
                $cacheKey,
                self::$cacheDuration,
                function () use ($modelClass) {
                    try {
                        /** @var Model $model */
                        $model = app($modelClass)->newInstance();
                        $directFields = collect($model->getFillable())
                            ->merge([
                                'id',
                                'created_at',
                                'updated_at',
                            ]);
                        $accessors = collect(get_class_methods($model))
                            ->filter(fn ($method) => str_starts_with($method, 'get') && str_ends_with($method, 'Attribute'))
                            ->map(fn ($method) => Str::snake(str_replace([
                                'get',
                                'Attribute',
                            ], '', $method)));
                        $appends = collect($model->getAppends());
                        $fields = $directFields->merge($accessors)->merge($appends)->unique();
                        $relationFields = collect();
                        $blacklist = [
                            '__toString',
                            'push',
                            'pushQuietly',
                            'restore',
                            'deletePreservingMedia',
                            'activities',
                            'updateTimestamps',
                            'connection',
                            'media',
                            'attributesToArray',
                            'freshTimestampString',
                            'getDateFormat',
                            'deleteRelatedModels',
                            'restoreRelatedModels',
                        ];

                        foreach (get_class_methods($model) as $method) {
                            if (in_array($method, $blacklist, true)) {
                                continue;
                            }

                            try {
                                $reflection = new ReflectionMethod($model, $method);

                                if ($reflection->getNumberOfParameters() === 0 && $reflection->isPublic() && ! $reflection->isStatic() && $reflection->getDeclaringClass()
                                    ->getName() === $modelClass) {
                                    $returnType = $reflection->getReturnType();

                                    if ($returnType && is_subclass_of((string) $returnType, Relation::class)) {
                                        $relation = $model->{$method}();

                                        if ($relation instanceof Relation) {
                                            $related = $relation->getRelated();
                                            $relatedFields = $related->getFillable();

                                            foreach ($relatedFields as $field) {
                                                $relationFields->push("{$method}.{$field}");
                                            }
                                        }
                                    }
                                }
                            } catch (Throwable $e) {
                                Diagnostics::record('base', 'tooling', 'model.relation_probe_skipped', fn (): array => ['exception_class' => $e::class], 'notice');
                            }
                        }

                        return $fields->merge($relationFields)
                            ->unique()
                            ->sort()
                            ->mapWithKeys(fn ($field) => [$field => $field])
                            ->toArray();
                    } catch (Throwable $e) {
                        Diagnostics::failure('base', 'error.getting.field.suggestions.for.model', $e);

                        return [];
                    }
                }
            );
    }

    public static function resolveFieldCast(string $modelClass, string $field): ?string
    {
        if (! class_exists($modelClass)) {
            return null;
        }
        $cacheKey = self::cacheKey('field_cast_' . md5($modelClass . '_' . $field));

        return self::getCache()
            ->remember($cacheKey, self::$cacheDuration, function () use ($modelClass, $field) {
                try {
                    $model = new $modelClass;
                    $parts = explode('.', $field);

                    foreach ($parts as $i => $part) {
                        if ($i === array_key_last($parts)) {
                            return $model->getCasts()[$part] ?? null;
                        }

                        if (! method_exists($model, $part)) {
                            return null;
                        }
                        $relation = $model->{$part}();

                        if (! $relation instanceof Relation) {
                            return null;
                        }
                        $model = $relation->getRelated();
                    }
                } catch (Throwable $e) {
                    Diagnostics::failure('base', 'error.resolving.field.cast.for', $e);

                    return null;
                }

                return null;
            });
    }

    private static function getAppModels(array $excludedModels = [], array $includedModels = []): array
    {
        try {
            $path = app_path('Models');

            if (! File::exists($path)) {
                return [];
            }
            $models = collect();

            foreach (File::allFiles($path) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relativePath = Str::beforeLast(str_replace(DIRECTORY_SEPARATOR, '\\', $file->getRelativePathname()), '.php');
                $fullClass = "App\\Models\\{$relativePath}";

                if (in_array($fullClass, $excludedModels, true)) {
                    continue;
                }

                if ((bool) $includedModels && ! in_array($fullClass, $includedModels, true)) {
                    continue;
                }

                if (class_exists($fullClass) && is_subclass_of($fullClass, Model::class)) {
                    $models->push($fullClass);
                }
            }

            return $models->toArray();
        } catch (Exception $e) {
            Diagnostics::failure('base', 'error.getting.app.models', $e);

            return [];
        }
    }

    private static function cacheKey(string $suffix): string
    {
        return self::$cachePrefix . self::cacheVersion() . '_' . $suffix;
    }

    private static function cacheVersion(): int
    {
        return max(1, (int) Cache::get(self::$cacheVersionKey, 1));
    }

    private static function bumpCacheVersion(): void
    {
        Cache::forever(self::$cacheVersionKey, self::cacheVersion() + 1);
    }

    private static function getCache()
    {
        return self::supportsTag() ? Cache::tags([self::$cacheTag]) : Cache::driver();
    }

    private static function getModuleModels(array $excludedModules = [], array $excludedModels = [], array $includedModels = []): array
    {
        try {
            $allModuleModels = [];

            foreach (ModuleHelpers::getAllModulePaths() as $modulePath) {
                $moduleName = basename($modulePath);

                if (in_array($moduleName, $excludedModules, true)) {
                    continue;
                }
                $moduleModels = ModuleHelpers::getModuleModels($moduleName);
                $filteredModels = collect($moduleModels)
                    ->filter(function ($modelClass) use ($excludedModels, $includedModels) {
                        if (in_array($modelClass, $excludedModels, true)) {
                            return false;
                        }

                        if ((bool) $includedModels && ! in_array($modelClass, $includedModels, true)) {
                            return false;
                        }

                        return class_exists($modelClass) && is_subclass_of($modelClass, Model::class);
                    })->toArray();
                $allModuleModels = array_merge($allModuleModels, $filteredModels);
            }

            return $allModuleModels;
        } catch (Exception $e) {
            Diagnostics::failure('base', 'error.getting.module.models', $e);

            return [];
        }
    }

    private static function supportsTag(): bool
    {
        return in_array(config('cache.default'), [
            'redis',
            'memcached',
        ], true);
    }
}
