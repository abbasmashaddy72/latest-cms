<?php

declare(strict_types=1);

// Edit only overrides here. Definitions belong to Modules/{Module}/config/diagnostics.php.
// Example: ['incore' => ['categories' => ['models' => ['created' => false]]]].
$moduleOverrides = [];

// Preserve event definitions when a category is overridden with true/false/null.
$merge = static function (mixed $definition, mixed $override) use (&$merge): mixed {
    if (! is_array($override)) {
        if (is_array($definition)) {
            $definition['enabled'] = $override;

            return $definition;
        }

        return $override;
    }
    $definition = is_array($definition) ? $definition : ['enabled' => $definition];

    foreach ($override as $key => $value) {
        $definition[$key] = array_key_exists($key, $definition) ? $merge($definition[$key], $value) : $value;
    }

    return $definition;
};

$aliases = [];
$modules = [
    'application' => [
        'enabled' => null,
        'level' => null,
        'categories' => [
            'requests' => null,
            'api' => null,
            'console' => null,
            'schedule' => null,
            'resources' => null,
            'actions' => null,
            'widgets' => null,
            'livewire' => null,
            'availability' => null,
            'models' => null,
            'database' => null,
            'jobs' => null,
            'events' => null,
            'notifications' => null,
            'policies' => null,
            'services' => null,
            'integrations' => null,
            'frontend' => [
                'javascript' => null,
                'alpine' => null,
                'livewire' => null,
                'requests' => null,
            ],
        ],
    ],
];

// Configuration loading happens before providers; no registry, database or closures
// are retained in the resulting array, including when Artisan caches configuration.
foreach (glob(base_path('Modules/*/config/diagnostics.php')) ?: [] as $path) {
    $definition = require $path;

    if (! is_array($definition)) {
        throw new LogicException('Module diagnostics configuration must return an array: ' . $path);
    }
    $module = strtolower(basename(dirname($path, 2)));
    $modules[$module] = $definition;
    $manifestContents = file_get_contents(dirname($path, 2) . '/module.json');

    if ($manifestContents === false) {
        throw new LogicException('Cannot read diagnostics module manifest: ' . $module);
    }
    $manifest = json_decode($manifestContents, true, 512, JSON_THROW_ON_ERROR);

    if (! is_array($manifest)) {
        throw new LogicException('Invalid diagnostics module manifest: ' . $module);
    }

    foreach ([$manifest['key'] ?? $module, $manifest['alias'] ?? $module, ...(array) ($manifest['aliases'] ?? [])] as $alias) {
        if (is_string($alias) && preg_match('/^[a-z][a-z0-9_]*$/D', $alias)) {
            if (isset($aliases[$alias]) && $aliases[$alias] !== $module) {
                throw new LogicException('Ambiguous diagnostics module alias: ' . $alias);
            }
            $aliases[$alias] = $module;
        }
    }
}

foreach ($moduleOverrides as $module => $override) {
    $module = $aliases[$module] ?? $module;

    if (! isset($modules[$module])) {
        throw new LogicException('Unknown diagnostics module override: ' . $module);
    }
    $modules[$module] = $merge($modules[$module], $override);
}

return [
    'defaults' => ['enabled' => false, 'level' => 'notice'],
    'aliases' => $aliases,
    'enabled' => (bool) env('DIAGNOSTICS_ENABLED', false),
    'level' => env('DIAGNOSTICS_LEVEL', 'warning'),
    // All category and event controls live here or in Modules/*/config/diagnostics.php.
    // No per-category or per-module .env switches. Null inherits the global level.
    'categories' => [
        'database' => ['enabled' => false, 'slow' => true],
        'models' => ['enabled' => false],
        'events' => ['enabled' => false],
        'policies' => ['enabled' => false],
        'livewire' => ['enabled' => false],
        'frontend' => ['enabled' => false],
        'requests' => ['enabled' => true],
        'actions' => ['enabled' => true],
        'jobs' => ['enabled' => true],
        'services' => ['enabled' => true],
        'issue_analysis' => ['enabled' => true],
    ],
    'max_events' => 250,
    'console' => ['enabled' => false, 'max_events' => 30],
    'browser' => ['enabled' => false, 'max_events' => 50],
    'performance' => [
        'deployed_sample_percent' => 2,
        'query_evidence_limit' => 500,
    ],
    'thresholds' => [
        'slow_query_ms' => 1000,
        'duration_ms' => 1000,
        'queries' => 100,
        'repeated_queries' => 5,
    ],
    // Existing Developer issue database: file logging continues if this is off.
    'database_logging' => ['enabled' => (bool) env('DIAGNOSTICS_DB_ENABLED', true)],
    'retention' => [
        'log_days' => 14,
        'debug_days' => 7,
        'performance_days' => 30,
        'resolved_days' => 90,
        'analysis_days' => 90,
        'compliance_days' => 180,
        'occurrences_per_issue' => 100,
        'occurrence_days' => 90,
    ],
    'modules' => $modules,
];
