<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use Closure;
use Illuminate\Support\Arr;

/** Resolves null as inheritance; booleans at the deepest configured scope win. */
final readonly class DiagnosticPolicy
{
    public function __construct(private array|Closure $configuration = []) {}

    public function enabled(string $module, string $category, ?string $event = null): bool
    {
        return $this->setting(strtolower($module), $category, $event, 'enabled') === true;
    }

    public function accepts(string $module, string $category, string $severity, ?string $event = null): bool
    {
        $ranks = [
            'debug' => 100,
            'info' => 200,
            'notice' => 250,
            'warning' => 300,
            'error' => 400,
            'critical' => 500,
            'alert' => 550,
            'emergency' => 600,
        ];
        $level = $this->level($module, $category, $event);

        return isset($ranks[$severity], $ranks[$level]) && $ranks[$severity] >= $ranks[$level];
    }

    public function level(string $module, string $category, ?string $event = null): string
    {
        $value = $this->setting(strtolower($module), $category, $event, 'level');

        return is_string($value) ? $value : 'invalid';
    }

    public function browser(string $module, string $feature, ?string $event = null): bool
    {
        return ($this->current()['browser']['enabled'] ?? false) === true
            && $this->enabled($module, 'frontend.' . $feature, $event);
    }

    public function console(string $module = 'application', ?string $event = null, string $severity = 'debug'): bool
    {
        return ($this->current()['console']['enabled'] ?? false) === true
            && $this->enabled($module, 'console', $event) && $this->accepts($module, 'console', $severity, $event);
    }

    /** Allows adapters to avoid stack/context work when no module captures this event. */
    public function any(string $category, ?string $event = null, string $severity = 'debug'): bool
    {
        $snapshot = new self($this->current());

        foreach (array_keys((array) ($snapshot->current()['modules'] ?? [])) as $module) {
            if ($snapshot->enabled($module, $category, $event) && $snapshot->accepts($module, $category, $severity, $event)) {
                return true;
            }
        }

        return false;
    }

    private function current(): array
    {
        $configuration = $this->configuration instanceof Closure ? ($this->configuration)() : $this->configuration;

        if (isset($configuration['temporary']['expires_at']) && $configuration['temporary']['expires_at'] <= time()) {
            return (array) ($configuration['base_policy'] ?? []);
        }

        return $configuration;
    }

    private function setting(string $module, string $category, ?string $event, string $setting): mixed
    {
        $configuration = $this->current();
        $module = (string) ($configuration['aliases'][$module] ?? $module);
        $moduleNode = $configuration['modules'][$module] ?? null;

        if (! is_array($moduleNode)) {
            return $setting === 'enabled' ? false : 'invalid';
        }
        // Unknown categories fail closed instead of silently enabling new producers.
        $moduleCategories = (array) ($moduleNode['categories'] ?? []);

        if (! Arr::has($moduleCategories, $category)) {
            return $setting === 'enabled' ? false : 'invalid';
        }
        $value = $configuration[$setting] ?? $configuration['defaults'][$setting] ?? ($setting === 'enabled' ? false : 'debug');

        foreach ($this->nodes((array) ($configuration['categories'] ?? []), $category, $event) as $node) {
            $value = $this->inherit($value, $node, $setting);
        }
        $value = $this->inherit($value, $moduleNode, $setting);

        foreach ($this->nodes($moduleCategories, $category, $event) as $node) {
            $value = $this->inherit($value, $node, $setting);
        }

        return $value;
    }

    private function inherit(mixed $parent, mixed $node, string $setting): mixed
    {
        $value = is_array($node) ? ($node[$setting] ?? null) : ($setting === 'enabled' ? $node : null);

        return $value === null ? $parent : $value;
    }

    private function nodes(array $categories, string $category, ?string $event): array
    {
        $nodes = [];
        $path = '';

        foreach (explode('.', $category) as $part) {
            $path = $path === '' ? $part : $path . '.' . $part;

            if (! Arr::has($categories, $path)) {
                continue;
            }
            $node = Arr::get($categories, $path);
            $nodes[] = $node;

            if ($event !== null && is_array($node)) {
                $parts = explode('.', $event);
                $leaf = end($parts);
                preg_match('/(?:^|[._])(creating|created|updating|updated|deleting|deleted|restoring|restored|started|completed|failed|dispatched|sending|sent|cancelled|rejected|processed|accepted|denied|expired|retrying|queued|committed)$/D', $event, $phase);

                foreach (array_unique([$phase[1] ?? $leaf, $leaf, $event]) as $name) {
                    if (array_key_exists($name, $node)) {
                        $nodes[] = $node[$name];
                    }

                    if (array_key_exists($name, (array) ($node['events'] ?? []))) {
                        $nodes[] = $node['events'][$name];
                    }
                }
            }
        }

        return $nodes;
    }
}
