<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use FilesystemIterator;
use Illuminate\Support\Facades\Route;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ModuleInventory
{
    public function snapshot(): array
    {
        $registry = app(ModuleRegistry::class);
        $enabled = (new ManifestLoader(base_path('Modules')))->enabled(base_path('modules_statuses.json'), $registry);
        $loaded = app()->getLoadedProviders();
        $result = [];

        foreach ($registry->all() as $module) {
            $root = 'Modules/' . $module->moduleName;
            $manifest = json_decode(file_get_contents(base_path($root . '/module.json')), true, 512, JSON_THROW_ON_ERROR);
            $composer = json_decode(file_get_contents(base_path($root . '/composer.json')), true, 512, JSON_THROW_ON_ERROR);
            $prefix = 'Modules\\' . $module->moduleName . '\\';
            $routes = [];

            foreach (Route::getRoutes()->getRoutes() as $route) {
                if (str_starts_with($route->getActionName(), $prefix)) {
                    $routes[] = [
                        'methods' => $route->methods(),
                        'uri' => $route->uri(),
                        'name' => $route->getName(),
                        'handler' => $route->getActionName(),
                    ];
                }
            }
            $files = [];

            foreach ([
                'app/Plugins',
                'app/Filament/Resources',
                'app/Filament/Pages',
                'app/Filament/Widgets',
                'app/Console',
                'database/migrations',
                'resources/views',
                'lang',
                'tests',
                'config',
            ] as $surface) {
                $directory = base_path($root . '/' . $surface);
                $count = 0;

                if (is_dir($directory)) {
                    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                        $count += $file->isFile() ? 1 : 0;
                    }
                }
                $files[$surface] = $count;
            }
            $surfaceGroups = $manifest['surfaces'] ?? [];
            $surfaceCounts = [];

            foreach (['resources', 'pages', 'widgets', 'other'] as $kind) {
                $surfaceCounts[$kind] = is_array($surfaceGroups[$kind] ?? null) ? count($surfaceGroups[$kind]) : 0;
            }
            $customPanels = [];

            foreach ($manifest['custom_permissions'] ?? [] as $permission) {
                $customPanels[$permission['name']] = $permission['panels'];
            }
            $result[$module->key] = [
                'manifest_schema' => 'grouped-surfaces-v1',
                'manifest_surface_counts' => $surfaceCounts,
                'custom_permission_panels' => $customPanels,
                'module' => $module->moduleName,
                'version' => $module->version,
                'enabled_globally' => in_array($module->key, $enabled, true),
                'tenant_entitlement' => 'context-dependent; not inferred from central inventory',
                'type' => $module->type,
                'requires' => $module->hardDependencies(),
                'optional' => $module->optional,
                'providers' => array_map(fn (string $provider): array => ['class' => $provider, 'loaded' => isset($loaded[$provider])], $manifest['providers'] ?? []),
                'contexts' => $module->contexts,
                'files' => $files,
                'routes' => $routes,
                'permissions' => $module->permissions,
                'widgets' => array_map(fn ($widget): array => get_object_vars($widget), $module->widgets),
                'surfaces' => array_map(fn ($surface): array => get_object_vars($surface), $module->surfaces),
                'documentation' => array_map(fn ($page): array => get_object_vars($page), $module->documentation),
                'configuration' => array_map(fn ($value): array => [...get_object_vars($value), 'default' => $value->secret ? '[redacted]' : $value->default], $module->configuration),
                'composer_requirements' => $composer['require'] ?? [],
                'migration_paths' => $module->migrationPaths,
                'migration_context' => $module->migrationContext,
            ];
        }

        return [
            'schema_version' => 1,
            'tool_version' => 'developer-inventory.v1',
            'generated_at' => now()->toIso8601String(),
            'source_hash' => app(SourceIdentity::class)->hash(),
            'modules' => $result,
        ];
    }
}
