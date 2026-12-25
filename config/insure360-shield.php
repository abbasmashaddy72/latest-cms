<?php

declare(strict_types=1);

/**
 * Manifest-owned permission definitions. All public keys and the module catalogue
 * are derived from the same `surfaces` and `custom_permissions` in module.json.
 * Never rename a persisted permission without migrating its existing grants.
 */
$modules = [];
$namespaces = [];
$surfaceOwners = [];
$customOwners = [];
$thirdParty = [];
$pageNames = [];
$customSurfaces = [];

foreach (glob(base_path('Modules/*/module.json')) ?: [] as $path) {
    $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $key = $manifest['key'] ?? null;
    $surfaces = $manifest['surfaces'] ?? null;
    $custom = $manifest['custom_permissions'] ?? null;

    if (! is_string($key) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $key)
        || isset($modules[$key]) || ! is_array($surfaces) || ! is_array($custom)) {
        throw new RuntimeException("Invalid module permission manifest [{$path}].");
    }

    $externalGrants = $manifest['external_grants'] ?? [];

    if (! is_array($externalGrants) || ! array_is_list($externalGrants)) {
        throw new RuntimeException("Invalid external grant sets in [{$path}].");
    }

    foreach ($externalGrants as $grant) {
        if (! is_array($grant) || ! is_array($grant['guards'] ?? null) || ! array_is_list($grant['guards'])
            || $grant['guards'] === [] || array_diff($grant['guards'], ['customer', 'sub_agent']) !== []
            || ! is_array($grant['names'] ?? null) || ! array_is_list($grant['names']) || $grant['names'] === []
            || array_filter($grant['names'], static fn (mixed $name): bool => ! is_string($name) || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_:]*$/D', $name)) !== []
            || (isset($grant['line']) && ! in_array($grant['kind'] ?? null, ['policy', 'claim'], true))) {
            throw new RuntimeException("Invalid external grant definition in [{$path}].");
        }
    }

    $definition = [
        'resources' => [],
        'pages' => [],
        'widgets' => [],
        'custom' => [],
        'custom_permissions' => [],
        'baselines' => $manifest['permission_baselines'] ?? [],
        'external_grants' => $externalGrants,
        'permission_migrations' => $manifest['permission_migrations'] ?? [],
    ];
    $pageActions = [];

    foreach (['resources', 'pages', 'widgets'] as $kind) {
        if (! isset($surfaces[$kind]) || ! is_array($surfaces[$kind]) || ! array_is_list($surfaces[$kind])) {
            throw new RuntimeException("Invalid surfaces.{$kind} in [{$path}].");
        }

        foreach ($surfaces[$kind] as $surface) {
            $class = $surface['class'] ?? null;
            $settings = $surface['permissions'] ?? null;

            if (! is_string($class) || $class === '' || ! is_array($settings)) {
                // Unprotected or deliberately non-Shield surfaces do not generate abilities.
                continue;
            }

            if (! array_key_exists('identifier', $settings)) {
                // Some surfaces have access requirements but intentionally do
                // not declare a Shield permission identifier.
                $customSurfaces[$kind][$class] = $settings['requires'] ?? $settings['names'] ?? [];

                continue;
            }

            if (! isset($settings['prefixes'], $settings['underscored'])) {
                throw new RuntimeException("Incomplete Shield permission binding for [{$class}] in [{$path}].");
            }
            $identifier = $settings['identifier'];
            $prefixes = $settings['prefixes'];
            $underscored = $settings['underscored'];

            if (! is_string($identifier) || $identifier === '' || ! is_array($prefixes)
                || ! array_is_list($prefixes) || ! is_array($underscored) || ! array_is_list($underscored)
                || array_diff($underscored, $prefixes) !== []) {
                throw new RuntimeException("Invalid permission binding for [{$class}] in [{$path}].");
            }

            if (isset($surfaceOwners[$class])
                && ! ($kind === 'widgets'
                    && in_array($surfaceOwners[$class], $manifest['dependencies'] ?? [], true)
                    && ($modules[$surfaceOwners[$class]]['widgets'][$class]['identifier'] ?? null) === $identifier
                    && ($modules[$surfaceOwners[$class]]['widgets'][$class]['prefixes'] ?? null) === $prefixes
                    && ($modules[$surfaceOwners[$class]]['widgets'][$class]['underscored'] ?? null) === $underscored)) {
                throw new RuntimeException("Duplicate Shield class [{$class}] in [{$path}]; already owned by [{$surfaceOwners[$class]}].");
            }
            $surfaceOwners[$class] ??= $key;
            $definition[$kind][$class] = [
                'identifier' => $identifier,
                'prefixes' => $prefixes,
                'underscored' => $underscored,
                'panels' => $surface['panels'] ?? [],
                'scope_identifier' => $settings['scope_identifier'] ?? true,
            ];

            if ($kind === 'pages') {
                foreach ($settings['actions'] ?? [] as $action) {
                    $prefix = $action['prefix'] ?? null;
                    $actionIdentifier = $action['identifier'] ?? null;

                    if (! is_string($prefix) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $prefix)
                        || ! is_string($actionIdentifier) || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_:]*$/D', $actionIdentifier)
                        || ! is_array($surface['panels'] ?? null) || ($surface['panels'] ?? []) === []) {
                        throw new RuntimeException("Invalid Page action permission for [{$class}] in [{$path}].");
                    }

                    $pageActions[] = [
                        'name' => $prefix . '_' . $actionIdentifier,
                        'label' => $action['label'] ?? null,
                        'group' => $action['group'] ?? null,
                        'panels' => $surface['panels'],
                    ];
                }
            }

            if (! str_starts_with($class, 'Modules\\')) {
                $thirdParty[$class] = $key;
            }

            if ($kind === 'pages' && count($prefixes) === 1) {
                $pageNames[$class] = $prefixes[0] . '_' . $identifier;
            }
        }
    }

    $custom = [...$custom, ...$pageActions];
    $definition['custom_permissions'] = $custom;

    foreach ($custom as $entry) {
        if (! is_array($entry) || ! is_string($entry['name'] ?? null)
            || ! is_array($entry['panels'] ?? null) || ! array_is_list($entry['panels'])
            || $entry['panels'] === []) {
            throw new RuntimeException("Unscoped custom permission in [{$path}].");
        }
        $name = $entry['name'];

        if ($name === '' || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_:]*$/D', $name)
            || array_filter($entry['panels'], static fn (mixed $panel): bool => ! is_string($panel) || $panel === '') !== []) {
            throw new RuntimeException("Invalid custom permission [{$name}] in [{$path}].");
        }

        if (isset($customOwners[$name])) {
            throw new RuntimeException("Duplicate custom permission [{$name}] in [{$path}]; already owned by [{$customOwners[$name]}].");
        }
        $customOwners[$name] = $key;
        $definition['custom'][] = $name;
    }

    $modules[$key] = $definition;
    $namespaces[$key] = basename(dirname($path));
}

ksort($modules);
ksort($namespaces);

return [
    'resource_defaults' => array_map(static fn (string $method): string => strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $method)), (require base_path('config/filament-shield.php'))['policies']['methods']),
    'legacy_page_permissions' => $pageNames,
    'module_namespaces' => $namespaces,
    'third_party_resources' => $thirdParty,
    'custom_access_surfaces' => $customSurfaces,
    'modules' => $modules,
];
