<?php

declare(strict_types=1);

namespace Modules\Base\Modules;

use JsonException;
use LogicException;

readonly class ManifestLoader
{
    public function __construct(private string $directory) {}

    public function load(): ModuleRegistry
    {
        $registry = new ModuleRegistry;

        $moduleManifests = glob($this->directory . '/*/module.json');

        foreach (($moduleManifests ? $moduleManifests : []) as $path) {
            $registry->register($this->moduleDefinition($path));
        }
        $registry->validate();

        return $registry;
    }

    public function enabled(string $statusPath, ModuleRegistry $registry): array
    {
        $statuses = $this->read($statusPath);
        $byName = [];

        foreach ($registry->all() as $module) {
            $byName[$module->moduleName] = $module->key;
        }
        $enabled = [];

        foreach ($statuses as $name => $status) {
            if (! array_key_exists($name, $byName) || ! is_bool($status)) {
                throw new LogicException("Unknown module or malformed status [{$name}].");
            }

            if ($status) {
                $enabled[] = $byName[$name];
            }
        }
        $registry->validateEnabled($enabled);

        return $enabled;
    }

    /** @return list<string> */
    private static function surfacePermissions(array $definition): array
    {
        if (! isset($definition['identifier'])) {
            return array_values(array_unique([...($definition['names'] ?? []), ...($definition['requires'] ?? [])]));
        }
        $names = [];

        foreach ($definition['prefixes'] ?? [] as $prefix) {
            $identifier = in_array($prefix, $definition['underscored'] ?? [], true)
                ? str_replace('::', '_', $definition['identifier'])
                : $definition['identifier'];
            $names[] = $prefix . '_' . $identifier;
        }

        return array_values(array_unique([...$names, ...($definition['requires'] ?? [])]));
    }

    private function moduleDefinition(string $path): ModuleDefinition
    {
        $data = $this->read($path);
        $owner = basename(dirname($path));

        if (($data['name'] ?? null) !== $owner) {
            throw new LogicException("Module manifest/path mismatch [{$owner}].");
        }

        foreach ([
            'key',
            'version',
            'type',
            'requires',
            'optional',
            'conflicts',
            'provides',
            'contexts',
            'commercial',
        ] as $field) {
            if (! array_key_exists($field, $data)) {
                throw new LogicException("Incomplete manifest [{$owner}:{$field}].");
            }
        }

        if (! is_bool($data['commercial'])) {
            throw new LogicException("Invalid commercial flag [{$owner}].");
        }

        if (isset($data['demo_datasets']) || isset($data['platform_demo_seeders'])) {
            throw new LogicException("Legacy demo manifest keys in [{$owner}]; use demo.tenant and demo.central.");
        }

        $demo = $data['demo'] ?? [];

        if (! is_array($demo) || array_diff(array_keys($demo), ['tenant', 'central']) !== []) {
            throw new LogicException("Invalid demo manifest configuration in [{$owner}].");
        }

        $documentationFile = dirname($path) . '/docs/developer-manifest.json';
        $documentation = is_file($documentationFile) ? $this->read($documentationFile) : null;

        if ($documentation !== null && isset($data['documentation'])) {
            throw new LogicException("Duplicate documentation registration [{$owner}].");
        }

        if ($documentation !== null && ($documentation['schema_version'] ?? null) !== 1) {
            throw new LogicException("Unsupported documentation manifest [{$owner}].");
        }
        $docs = array_map(fn (array $page): DocumentationDefinition => new DocumentationDefinition(...$page), $documentation['pages'] ?? $data['documentation'] ?? []);
        $configuration = array_map(fn (array $setting): ConfigurationDefinition => new ConfigurationDefinition(...$setting), $data['configuration'] ?? []);
        $widgets = [];
        $surfaces = [];
        $surfacePermissions = [];

        foreach ([
            'resources' => 'resource',
            'pages' => 'page',
            'widgets' => 'widget',
            'other' => null,
        ] as $group => $type) {
            foreach ($data['surfaces'][$group] ?? [] as $surface) {
                $kind = $type ?? ($surface['kind'] ?? null);
                $binding = $surface['permissions'] ?? [];
                $permissionNames = self::surfacePermissions($binding);

                if ($group === 'pages') {
                    foreach ($binding['actions'] ?? [] as $action) {
                        $permissionNames[] = $action['prefix'] . '_' . $action['identifier'];
                    }
                    $permissionNames = array_values(array_unique($permissionNames));
                }
                $required = $binding['requires'] ?? $binding['names'] ?? [];
                // Shield CRUD abilities are generated independently. Only
                // existing explicit requirements gate a resource's visibility.
                $access = $surface['accessPermissions'] ?? ($group === 'resources' ? $required : ($required ?: $permissionNames));
                $surfacePermissions = [...$surfacePermissions, ...$permissionNames];
                $class = $surface['class'] ?? null;
                $panels = $surface['surfacePanels'] ?? $surface['panels'] ?? [];

                if (($surface['registry'] ?? true) !== false) {
                    $surfaces[] = new SurfaceDefinition(
                        key: $surface['key'],
                        kind: $kind,
                        contexts: $surface['contexts'] ?? $data['contexts'],
                        permissions: $access,
                        commercial: $surface['commercial'] ?? false,
                        panels: $panels,
                        implementation: $class,
                    );
                }

                // A declared Shield widget is not necessarily available to the
                // configurable dashboard. Only registered catalogue widgets have
                // display metadata; retain that distinction without another JSON list.
                if ($group === 'widgets' && isset($surface['size'])) {
                    $widgets[] = new WidgetDefinition(
                        key: $surface['widgetKey'] ?? $surface['key'],
                        label: $surface['label'] ?? $surface['key'],
                        capability: $class,
                        permissions: $required ?: $permissionNames,
                        panels: $surface['panels'] ?? [],
                        filters: $surface['filters'] ?? [],
                        size: $surface['size'],
                        refreshSeconds: $surface['refreshSeconds'] ?? 60,
                        cacheSeconds: $surface['cacheSeconds'] ?? 30,
                        version: $surface['version'] ?? '1.0.0',
                        properties: $surface['properties'] ?? [],
                        dashboards: $surface['dashboards'] ?? [],
                    );
                }
            }
        }

        $custom = array_column($data['custom_permissions'] ?? [], 'name');
        $permissions = array_values(array_unique([...$custom, ...$surfacePermissions]));

        return new ModuleDefinition(
            key: $data['key'],
            label: $data['display_name'] ?? $data['label'] ?? $owner,
            displayName: $data['display_name'] ?? null,
            icon: $data['icon'] ?? null,
            description: $data['description'] ?? null,
            dependencies: $data['dependencies'] ?? [],
            permissions: $permissions,
            moduleName: $owner,
            version: $data['version'],
            type: $data['type'],
            requires: $data['requires'],
            optional: $data['optional'],
            conflicts: $data['conflicts'],
            provides: $data['provides'],
            aliases: $data['aliases'] ?? [],
            contexts: $data['contexts'],
            commercial: $data['commercial'],
            documentation: $docs,
            configuration: $configuration,
            widgets: $widgets,
            surfaces: $surfaces,
            migrationContext: $data['migration_context'] ?? 'tenant',
            demoDatasets: $demo['tenant'] ?? [],
            platformDemoSeeders: array_map(static fn (string|array $entry): string => is_array($entry) ? $entry['seeder'] : $entry, $demo['central'] ?? []),
            platformDemoRequirements: array_map(static fn (string|array $entry): array => is_array($entry) ? ($entry['requires'] ?? []) : [], $demo['central'] ?? []),
            platformDemoProvisioning: array_map(static fn (string|array $entry): ?string => is_array($entry) ? ($entry['provision'] ?? null) : null, $demo['central'] ?? []),
        );
    }

    private function read(string $path): array
    {
        if (! is_file($path)) {
            throw new LogicException("Missing module metadata [{$path}].");
        }

        try {
            $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new LogicException("Invalid module JSON [{$path}].", previous: $exception);
        }

        if (! is_array($data) || array_is_list($data)) {
            throw new LogicException("Module metadata must be a JSON object [{$path}].");
        }

        return $data;
    }
}
