<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use LogicException;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;

readonly class ModuleMigrationCatalog
{
    public function __construct(private ModuleRegistry $registry) {}

    public function enabledModules(): array
    {
        return (new ManifestLoader(base_path('Modules')))->enabled(
            (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')),
            $this->registry,
        );
    }

    /** One physical file can intentionally serve both databases, with a repository in each. */
    public function ownership(string $file): string
    {
        $path = $this->relative($file);
        $override = config('module_migrations.ownership', [])[$path] ?? null;

        if ($override !== null) {
            if (! in_array($override, ['central', 'tenant', 'both'], true)) {
                throw new LogicException("Invalid migration ownership [{$path}].");
            }

            return $override;
        }

        if (str_starts_with($path, 'database/migrations/tenant/')) {
            return 'tenant';
        }

        if (in_array(realpath($file), array_map('realpath', config('tenant_migrations.base_files', [])), true)) {
            return 'both';
        }

        if (str_starts_with($path, 'database/migrations/')) {
            return 'central';
        }

        if (preg_match('#^Modules/([^/]+)/database/migrations/(.+)$#D', $path, $matches)) {
            foreach ($this->registry->all() as $module) {
                if ($module->moduleName === $matches[1]) {
                    return str_starts_with($matches[2], 'tenant/') ? 'tenant' : $module->migrationContext;
                }
            }
        }

        throw new LogicException("Migration has no declared database ownership [{$path}].");
    }

    public function files(string $context, ?array $keys = null): array
    {
        if (! in_array($context, ['central', 'tenant'], true)) {
            throw new LogicException('A central or tenant migration context is required.');
        }
        $enabled = $this->enabledModules();
        $selected = $keys === null ? $enabled : $this->registry->installationOrder($keys);
        $schemaRequired = [];

        if ($context === 'tenant') {
            do {
                $previous = $selected;

                foreach ($selected as $key) {
                    $dependencies = config('module_migrations.schema_dependencies', [])[$key] ?? [];
                    $schemaRequired = array_values(array_unique([...$schemaRequired, ...$this->registry->installationOrder($dependencies)]));
                }
                $selected = array_values(array_unique([...$selected, ...$schemaRequired]));
            } while ($previous !== $selected);
        }
        $paths = [];

        foreach ($selected as $key) {
            $module = $this->registry->get($key);

            if ((! in_array($key, $enabled, true) && ! in_array($key, $schemaRequired, true)) || ! in_array($context, $module->contexts, true)) {
                continue;
            }
            $root = module_path($module->moduleName, 'database/migrations');

            foreach ($module->migrationPaths as $path) {
                if (! is_file($path) && ! is_dir($path)) {
                    throw new LogicException("Declared module migration path does not exist [{$path}].");
                }
            }

            foreach ([$root, $root . '/tenant', ...$module->migrationPaths] as $path) {
                if (is_dir($path) || is_file($path)) {
                    $paths[] = $path;
                }
            }
        }

        if ($context === 'central') {
            $paths[] = database_path('migrations');
        } else {
            if (is_dir(database_path('migrations/tenant'))) {
                $paths[] = database_path('migrations/tenant');
            }
            $paths = [...$paths, ...config('tenant_migrations.base_paths', []), ...config('tenant_migrations.base_files', [])];
        }
        $files = $this->expand($paths);

        return array_values(array_filter($files, fn (string $file): bool => in_array($this->ownership($file), [$context, 'both'], true)));
    }

    /** Detect collisions before Laravel's keyBy() can silently overwrite a migration. */
    public function expand(array $paths): array
    {
        $files = [];

        foreach (array_unique($paths) as $path) {
            if (! is_file($path) && ! is_dir($path)) {
                throw new LogicException("Migration path does not exist [{$path}].");
            }

            $migrationFiles = glob(rtrim($path, '/') . '/*_*.php');

            foreach (is_file($path) ? [$path] : (($migrationFiles ? $migrationFiles : [])) as $file) {
                $canonical = realpath($file);

                if ($canonical === false || ! str_ends_with($canonical, '.php')) {
                    throw new LogicException("Invalid migration file [{$file}].");
                }
                $name = pathinfo($canonical, PATHINFO_FILENAME);

                if (isset($files[$name]) && $files[$name] !== $canonical) {
                    throw new LogicException("Duplicate migration name [{$name}]: [{$files[$name]}] and [{$canonical}].");
                }
                $files[$name] = $canonical;
            }
        }
        ksort($files);

        return $files;
    }

    public function relative(string $file): string
    {
        $path = realpath($file);
        $root = realpath(base_path()) . DIRECTORY_SEPARATOR;

        if ($path === false || ! str_starts_with($path, $root)) {
            throw new LogicException("Migration is outside the application [{$file}].");
        }

        return str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root)));
    }
}
