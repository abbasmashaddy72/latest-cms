<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Base\Contracts\ModulePermissionCatalogue;

/** Resolves resource, page, widget and panel-owned custom abilities from module.json. */
class ShieldPermissionCatalogue implements ModulePermissionCatalogue
{
    /** @return list<string> */
    public function runtimeResourcePrefixes(string $resource): array
    {
        $prefixes = method_exists($resource, 'getPermissionPrefixes')
            ? $resource::getPermissionPrefixes()
            : $this->prefixes($resource);
        $methods = config('filament-shield.resources.manage.' . $resource);

        if ($methods === null) {
            return $prefixes;
        }

        return array_values(array_intersect(array_map(Str::snake(...), (array) $methods), $prefixes));
    }

    public function usesCustomAccess(string $class, string $kind): bool
    {
        return array_key_exists($class, config('insure360-shield.custom_access_surfaces.' . $kind, []));
    }

    public function surfacePermission(string $class, string $kind): ?string
    {
        $definition = $this->definition($class, $kind);

        if ($definition !== null) {
            return $this->names($definition)[0] ?? null;
        }

        return config('insure360-shield.custom_access_surfaces.' . $kind)[$class][0] ?? null;
    }

    /** @return array<class-string, array<string, mixed>> */
    public function widgetDefinitionsForPanel(string $panel): array
    {
        $definitions = [];

        foreach (config('insure360-shield.modules', []) as $module) {
            foreach ($module['widgets'] ?? [] as $class => $settings) {
                if (in_array($panel, $settings['panels'], true)) {
                    $definitions[$class] = $settings;
                }
            }
        }

        return $definitions;
    }

    /** Resolve assignable names without importing another panel's capabilities. */
    public function forPanels(array $panels, array $modules): array
    {
        $names = [];

        foreach ($modules as $module) {
            $definition = config('insure360-shield.modules.' . $module, []);

            foreach ($definition['custom_permissions'] ?? [] as $entry) {
                if (array_intersect($panels, $entry['panels']) !== []) {
                    $names[] = $entry['name'];
                }
            }

            foreach (['resources', 'pages', 'widgets'] as $kind) {
                foreach ($definition[$kind] ?? [] as $class => $settings) {
                    if (array_intersect($panels, $settings['panels']) !== []) {
                        $names = [
                            ...$names,
                            ...($kind === 'resources' ? $this->resourcePermissions($class, $settings) : $this->names($settings)),
                        ];
                    }
                }
            }
        }

        return array_values(array_unique($names));
    }

    /** Role/availability baseline references are owned by the same manifests as their definitions. */
    public function baselineFor(string $scope): array
    {
        if (! in_array($scope, ['central', 'tenant'], true)) {
            throw new InvalidArgumentException("Unknown permission baseline [{$scope}].");
        }

        $names = [];

        foreach (config('insure360-shield.modules', []) as $module => $definition) {
            $baseline = $definition['baselines'][$scope] ?? [];

            if (! is_array($baseline) || ! array_is_list($baseline) || array_diff($baseline, $this->forModule($module)) !== []) {
                throw new InvalidArgumentException("Undeclared {$scope} baseline permission in [{$module}].");
            }

            $names = [...$names, ...$baseline];
        }

        return array_values(array_unique($names));
    }

    /** @return list<string> */
    public function forModule(string $module): array
    {
        return $this->moduleNames($module, true);
    }

    /**
     * The historical explicit catalogue is retained for immutable grant-name
     * snapshot checks. Runtime entitlement/assignment must use forModule(),
     * which also includes Shield's inherited default resource prefixes.
     *
     * @return list<string>
     */
    public function declaredForModule(string $module): array
    {
        return $this->moduleNames($module, false);
    }

    /** @return list<string> */
    public function resourcePermissions(string $resourceClass, ?array $settings = null): array
    {
        $settings ??= $this->resourceDefinition($resourceClass) ?? [];
        $settings['prefixes'] = $this->resourcePrefixes($resourceClass, $settings);

        return $this->names($settings);
    }

    /**
     * An empty manifest prefix list means "inherit Shield defaults", not
     * "disable all CRUD abilities". This preserves AuthorizedResource's
     * established default-prefix behavior.
     *
     * @return list<string>
     */
    public function resourcePrefixes(string $resourceClass, ?array $settings = null): array
    {
        $settings ??= $this->resourceDefinition($resourceClass) ?? [];
        $prefixes = $settings['prefixes'] ?? [];

        return $prefixes !== []
            ? $prefixes
            : (array) config('insure360-shield.resource_defaults', []);
    }

    /**
     * Resolve precisely the abilities the generator registers for a resource
     * in the active panel/guard. Audit and generation must use this single
     * resolver, including manifest underscored aliases and runtime overrides.
     *
     * @param list<string> $runtimePrefixes
     * @return array{prefixes:list<string>,names:list<string>,fallback:bool}
     */
    public function registeredResourcePermissions(string $resourceClass, string $identifier, array $runtimePrefixes): array
    {
        $declared = $this->resourceDefinition($resourceClass);

        if ($declared === null) {
            throw new InvalidArgumentException("Resource [{$resourceClass}] needs a permission definition in its module.json.");
        }

        $prefixes = $this->resourcePrefixes($resourceClass, $declared);

        // Some resources (for example Transaction) have context-specific
        // prefixes. Do not fabricate abilities that are inactive here.
        if ($runtimePrefixes !== []) {
            $prefixes = array_values(array_intersect($prefixes, $runtimePrefixes));
        }

        $fallback = $prefixes === [];

        if ($fallback) {
            // Existing legacy behavior: inherit Shield defaults when empty.
            $prefixes = (array) config('insure360-shield.resource_defaults', []);
        }

        $names = $this->resourcePermissions($resourceClass, [...$declared, 'prefixes' => $prefixes]);

        return [
            'prefixes' => array_values($prefixes),
            'names' => $names,
            'fallback' => $fallback,
        ];
    }

    /** @return list<string> */
    public function names(array $settings): array
    {
        if (! isset($settings['identifier']) || ! is_string($settings['identifier'])) {
            return array_values(array_unique($settings['names'] ?? []));
        }
        $names = [];

        foreach ($settings['prefixes'] ?? [] as $prefix) {
            $identifier = in_array($prefix, $settings['underscored'] ?? [], true)
                ? str_replace('::', '_', $settings['identifier'])
                : $settings['identifier'];
            $names[] = $prefix . '_' . $identifier;
        }

        return array_values(array_unique($names));
    }

    public function resourceDefinition(string $resourceClass): ?array
    {
        return $this->definition($resourceClass, 'resources');
    }

    public function definition(string $class, string $kind): ?array
    {
        foreach (config('insure360-shield.modules', []) as $module) {
            if (isset($module[$kind][$class])) {
                return $module[$kind][$class];
            }
        }

        return null;
    }

    /** @return list<string> */
    public function prefixes(string $resourceClass): array
    {
        return $this->resourcePrefixes($resourceClass);
    }

    /**
     * Explicit module panel ownership; no guard-wide/historical discovery.
     * The calling panel's guard remains authoritative and tenant entitlements
     * are enforced by the RoleResource and PermissionRegistry.
     *
     * @return array<string, string>
     */
    public function customForPanel(string $panelId): array
    {
        $names = [];

        foreach (config('insure360-shield.modules', []) as $module) {
            foreach ($module['custom_permissions'] ?? [] as $entry) {
                if (in_array($panelId, $entry['panels'] ?? [], true)) {
                    $names[$entry['name']] = $entry['name'];
                }
            }
        }
        ksort($names);

        return $names;
    }

    /**
     * Preserve permission ownership and optional presentation metadata without
     * changing the existing permission name used for authorization.
     *
     * @return array<string, array{name: string, module: string, label: ?string, group: ?string}>
     */
    public function customDefinitionsForPanel(string $panelId): array
    {
        $definitions = [];

        foreach (config('insure360-shield.modules', []) as $moduleKey => $module) {
            foreach ($module['custom_permissions'] ?? [] as $entry) {
                if (! is_array($entry) || ! in_array($panelId, $entry['panels'] ?? [], true)) {
                    continue;
                }

                $name = $entry['name'] ?? null;

                if (! is_string($name) || $name === '') {
                    continue;
                }

                // The permission name is global within a guard: never let one
                // panel assignment silently acquire another module's label.
                if (isset($definitions[$name]) && $definitions[$name]['module'] !== $moduleKey) {
                    throw new InvalidArgumentException("Custom permission [{$name}] has multiple module owners.");
                }

                $definitions[$name] = [
                    'name' => $name,
                    'module' => (string) $moduleKey,
                    'label' => is_string($entry['label'] ?? null) ? $this->translateMetadata((string) $moduleKey, 'actions', $entry['label'], $entry['label_key'] ?? null) : null,
                    'group' => is_string($entry['group'] ?? null) ? $this->translateMetadata((string) $moduleKey, 'navigations.groups', $entry['group']) : null,
                ];
            }
        }

        ksort($definitions);

        return $definitions;
    }

    /** @return list<string> */
    public function customForPanelAndModule(string $panelId, string $moduleKey): array
    {
        $definitions = config('insure360-shield.modules.' . $moduleKey . '.custom_permissions', []);

        return array_values(array_unique(array_map(
            static fn (array $entry): string => $entry['name'],
            array_filter($definitions, static fn (array $entry): bool => in_array($panelId, $entry['panels'], true)),
        )));
    }

    /** @return list<string> */
    public function modules(): array
    {
        return array_keys(config('insure360-shield.modules', []));
    }

    public function moduleFor(string $class): ?string
    {
        $owners = config('insure360-shield.third_party_resources', []);

        if (isset($owners[$class])) {
            return $owners[$class];
        }

        foreach (config('insure360-shield.module_namespaces', []) as $module => $namespace) {
            if (str_starts_with($class, 'Modules\\' . $namespace . '\\')) {
                return $module;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function moduleNames(string $module, bool $effective): array
    {
        $definition = config('insure360-shield.modules.' . $module);

        if (! is_array($definition)) {
            throw new InvalidArgumentException("Unknown Shield permission owner [{$module}].");
        }

        $names = $definition['custom'] ?? [];

        foreach (['resources', 'pages', 'widgets'] as $kind) {
            foreach ($definition[$kind] ?? [] as $class => $settings) {
                $resolved = $effective && $kind === 'resources'
                    ? $this->resourcePermissions($class, $settings)
                    : $this->names($settings);
                $names = [...$names, ...$resolved];
            }
        }

        return array_values(array_unique($names));
    }

    /** Offline grant audits have no translator; UI calls resolve labels in Laravel. */
    private function translateMetadata(string $module, string $family, string $label, ?string $translationKey = null): string
    {
        if (! function_exists('__')) {
            return $label;
        }

        $owner = (string) config('insure360-shield.module_namespaces.' . $module, $module);
        $namespace = strtolower($owner) === 'filament' ? 'filament-infrastructure' : strtolower($owner);
        $key = $translationKey ?? $namespace . '::' . $family . '.' . Str::slug($label, '_');
        $translated = __($key);

        return is_string($translated) && $translated !== $key ? $translated : $label;
    }
}
