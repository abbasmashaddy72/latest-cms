<?php

declare(strict_types=1);

namespace Modules\Base\Modules;

use InvalidArgumentException;

readonly class ModuleDefinition
{
    public function __construct(public string $key, public string $label, public ?string $description = null, public array $dependencies = [], public array $permissions = [], public array $migrationPaths = [], public array $seeders = [], public ?string $panelId = null, public ?string $icon = null, public ?string $moduleName = null, public string $version = '1.0.0', public string $type = 'business', public array $requires = [], public array $optional = [], public array $conflicts = [], public array $provides = [], public array $aliases = [], public array $contexts = ['central', 'tenant'], public bool $commercial = true, public array $documentation = [], public array $configuration = [], public array $widgets = [], public array $surfaces = [], public string $migrationContext = 'tenant', public array $demoDatasets = [], public array $platformDemoSeeders = [], public array $platformDemoRequirements = [], public array $platformDemoProvisioning = [], public ?string $displayName = null)
    {
        self::assertKey($key);
        if ($displayName !== null && (trim($displayName) === '' || mb_strlen($displayName) > 120)) {
            throw new InvalidArgumentException('Module display name must be a nonempty label of at most 120 characters.');
        }

        if (! in_array($migrationContext, ['central', 'tenant', 'both'], true)) {
            throw new InvalidArgumentException('Module migration context must be central, tenant, or both.');
        }

        foreach ($demoDatasets as $name => $dataset) {
            self::assertKey($name);

            if (! is_array($dataset) || ! is_string($dataset['label'] ?? null) || trim($dataset['label']) === ''
                || ! is_string($dataset['kind'] ?? null) || ! is_array($dataset['seeders'] ?? null)
                || ! array_is_list($dataset['seeders']) || $dataset['seeders'] === []) {
                throw new InvalidArgumentException('Demo datasets require a label, kind and ordered seeder list.');
            }

            foreach ($dataset['seeders'] as $seeder) {
                if (! is_string($seeder) || trim($seeder) === '') {
                    throw new InvalidArgumentException('Demo seeders must be nonempty class names.');
                }
            }

            foreach ($dataset['requires'] ?? [] as $dependency) {
                self::assertKey($dependency);
            }
        }

        foreach ($platformDemoSeeders as $name => $seeder) {
            self::assertKey($name);

            if (! is_string($seeder) || trim($seeder) === '') {
                throw new InvalidArgumentException('Platform demo seeders must be nonempty class names.');
            }
        }

        if (trim($label) === '' || ! preg_match('/^\d+\.\d+\.\d+(?:[-+][a-zA-Z0-9.-]+)?$/D', $version)) {
            throw new InvalidArgumentException('Module label and semantic version are required.');
        }

        if (! in_array($type, [
            'infrastructure',
            'business',
            'integration',
            'ui',
            'core',
        ], true)) {
            throw new InvalidArgumentException('Unknown module type.');
        }

        foreach ([
            $dependencies,
            $requires,
            $optional,
            $conflicts,
            $provides,
            $aliases,
            $permissions,
        ] as $keys) {
            if (! array_is_list($keys) || count($keys) !== count(array_unique($keys))) {
                throw new InvalidArgumentException('Module key lists must be unique lists.');
            }

            foreach ($keys as $value) {
                if (! is_string($value) || trim($value) === '') {
                    throw new InvalidArgumentException('Module key lists contain only nonempty strings.');
                }
            }
        }

        foreach ([
            $dependencies,
            $requires,
            $optional,
            $conflicts,
            $aliases,
        ] as $keys) {
            foreach ($keys as $value) {
                self::assertKey($value);
            }
        }

        if ($contexts === [] || ! array_is_list($contexts) || array_diff($contexts, [
            'central',
            'tenant',
        ]) !== []) {
            throw new InvalidArgumentException('Module contexts must declare central and/or tenant.');
        }

        foreach ([
            [
                $documentation,
                DocumentationDefinition::class,
            ],
            [
                $configuration,
                ConfigurationDefinition::class,
            ],
            [
                $widgets,
                WidgetDefinition::class,
            ],
            [
                $surfaces,
                SurfaceDefinition::class,
            ],
        ] as [$definitions, $class]) {
            foreach ($definitions as $definition) {
                if (! $definition instanceof $class) {
                    throw new InvalidArgumentException('Module contributions must use neutral metadata DTOs.');
                }
            }
        }
    }

    public static function assertKey(string $key): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $key)) {
            throw new InvalidArgumentException('Invalid module key.');
        }
    }

    public function hardDependencies(): array
    {
        return array_values(array_unique([
            ...$this->requires,
            ...$this->dependencies,
        ]));
    }
}
