<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Modules\Base\Modules\ModuleDefinition;
use Modules\Base\Modules\ModuleRegistry;
use RuntimeException;
use Throwable;

readonly class ModuleScaffolder
{
    public function __construct(private ModuleRegistry $registry, private Filesystem $files) {}

    public function generate(string $name, array $requires = ['base'], array $optionalTemplates = []): string
    {
        if (! preg_match('/^[A-Z][A-Za-z0-9]+$/D', $name)) {
            throw new InvalidArgumentException('Module names must be StudlyCase ASCII identifiers.');
        }
        $key = Str::snake($name);

        if (in_array($key, config('foundation.scaffolding.reserved_keys', []), true)) {
            throw new InvalidArgumentException('This module key is reserved by product policy.');
        }
        $target = rtrim((string) config('modules.paths.modules', base_path('Modules')), '/\\') . '/' . $name;

        if ($this->files->exists($target)) {
            throw new LogicException("Module directory already exists [{$name}].");
        }
        $requires = array_values(array_unique([
            'base',
            ...$requires,
        ]));

        foreach ($optionalTemplates as $bundle) {
            $requires = array_values(array_unique([
                ...$requires,
                ...$bundle['requires'] ?? [],
            ]));
        }
        $candidate = clone $this->registry;
        $candidate->register(new ModuleDefinition($key, $name, moduleName: $name, requires: $requires, commercial: false));
        $candidate->validate();
        $staging = $target . '-' . Str::uuid();

        try {
            $directories = [
                'app/Actions',
                'app/Contracts',
                'app/DTOs',
                'app/Models',
                'app/Providers',
                'app/Console',
                'app/Events',
                'app/Jobs',
                'app/Policies',
                'app/Services',
                'config',
                'database/migrations/tenant',
                'database/seeders',
                'docs',
                'lang/en',
                'resources/views',
                'routes',
                'tests/Unit',
                'tests/Feature',
            ];

            foreach ($directories as $directory) {
                $this->files->makeDirectory($staging . '/' . $directory, 0755, true, true);
                $this->files->put($staging . '/' . $directory . '/.gitkeep', '');
            }
            $substitutions = [
                '{{name}}' => $name,
                '{{key}}' => $key,
            ];
            $templates = [
                'provider.stub' => 'app/Providers/' . $name . 'ServiceProvider.php',
                'command.stub' => 'app/Console/ModuleStatus.php',
                'composer.stub' => 'composer.json',
                'config.stub' => 'config/config.php',
                'permissions.stub' => 'config/permissions.php',
                'test.stub' => 'tests/Unit/ModuleContractTest.php',
                'readme.stub' => 'README.md',
                'action.stub' => 'stubs/action.stub',
            ];

            foreach ($templates as $source => $destination) {
                $this->render(module_path('Developer', 'stubs/module/' . $source), $staging . '/' . $destination, $substitutions);
            }

            foreach ($optionalTemplates as $bundle) {
                foreach ($bundle['directories'] ?? [] as $directory) {
                    if (str_starts_with($directory, '/') || str_contains($directory, '..')) {
                        throw new InvalidArgumentException('Template directories must remain inside the generated module.');
                    }
                    $this->files->ensureDirectoryExists($staging . '/' . $directory);
                    $this->files->put($staging . '/' . $directory . '/.gitkeep', '');
                }

                foreach ($bundle['files'] ?? [] as $source => $destination) {
                    if (str_starts_with($destination, '/') || str_contains($destination, '..')) {
                        throw new InvalidArgumentException('Template targets must remain inside the generated module.');
                    }
                    $this->render(base_path($source), $staging . '/' . strtr($destination, $substitutions), $substitutions);
                }
            }
            $documentation = [];

            foreach ([
                'overview',
                'flows',
                'developer-kt',
                'configuration',
                'permissions',
                'widgets',
                'operations',
                'testing',
            ] as $topic) {
                $this->render(module_path('Developer', 'stubs/module/documentation.stub'), $staging . '/docs/' . $topic . '.md', [
                    ...$substitutions,
                    '{{topic}}' => $topic,
                ]);
                $documentation[] = [
                    'key' => str_replace('_', '-', $key) . '-' . $topic,
                    'source' => 'Modules/' . $name . '/docs/' . $topic . '.md',
                    'title' => $name . ' — ' . $topic,
                ];
            }
            $this->files->put($staging . '/docs/developer-manifest.json', json_encode(['schema_version' => 1, 'pages' => $documentation], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
            $manifest = [
                'name' => $name,
                'alias' => $key,
                'key' => $key,
                'label' => $name,
                'description' => 'Generated infrastructure; business capabilities require owner implementation.',
                'version' => '1.0.0',
                'type' => 'business',
                'priority' => 0,
                'providers' => ['Modules\\' . $name . '\Providers\\' . $name . 'ServiceProvider'],
                'files' => [],
                'dependencies' => [],
                'requires' => $requires,
                'optional' => [],
                'conflicts' => [],
                'provides' => [],
                'contexts' => [
                    'central',
                    'tenant',
                ],
                'commercial' => false,
                'aliases' => [],
                'custom_permissions' => [['name' => 'view_' . $key, 'panels' => ['central']]],
                'configuration' => [],
                'migration_context' => 'tenant',
                'surfaces' => [
                    'resources' => [],
                    'pages' => [],
                    'widgets' => [],
                    'other' => [
                        [
                            'key' => $key . '_status',
                            'class' => null,
                            'kind' => 'command',
                            'contexts' => ['central'],
                        ],
                    ],
                ],
            ];
            $this->files->put($staging . '/module.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

            if (! rename($staging, $target)) {
                throw new RuntimeException('Unable to publish generated module directory.');
            }
        } catch (Throwable $exception) {
            clearstatcache(true);
            $this->files->deleteDirectory($staging);

            throw $exception;
        }

        // Missing status entries already mean disabled. Do not mutate the installation or grants.
        return $target;
    }

    private function render(string $source, string $destination, array $substitutions): void
    {
        $path = realpath($source);

        if ($path === false || ! str_starts_with($path, base_path() . DIRECTORY_SEPARATOR) || ! str_ends_with($path, '.stub')) {
            throw new InvalidArgumentException('Templates must be repository-owned stub files.');
        }
        $this->files->ensureDirectoryExists(dirname($destination));
        $this->files->put($destination, strtr($this->files->get($path), $substitutions));
    }
}
