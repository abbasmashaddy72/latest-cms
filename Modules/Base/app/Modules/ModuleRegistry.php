<?php

declare(strict_types=1);

namespace Modules\Base\Modules;

use InvalidArgumentException;
use LogicException;

class ModuleRegistry
{
    private array $definitions = [];

    private array $aliases = [];

    private array $contributed = [];

    private bool $validated = false;

    /** @var list<string>|null Last successfully validated platform status list. */
    private ?array $validatedEnabled = null;

    public function register(ModuleDefinition $definition): void
    {
        foreach ([
            $definition->key,
            ...$definition->aliases,
        ] as $key) {
            if ($key === $definition->key && in_array($key, $definition->aliases, true)) {
                throw new LogicException('A module cannot alias its own key.');
            }

            if (isset($this->definitions[$key]) || isset($this->aliases[$key])) {
                throw new LogicException("Duplicate module key or alias [{$key}].");
            }
        }
        $this->validated = false;
        $this->validatedEnabled = null;
        $this->definitions[$definition->key] = $definition;

        foreach ($definition->aliases as $alias) {
            $this->aliases[$alias] = $definition->key;
        }
    }

    /** Existing owner providers enrich the manifest once, never create a second catalogue. */
    public function contribute(ModuleDefinition $contribution): void
    {
        $original = $this->get($contribution->key);

        if (isset($this->contributed[$original->key])) {
            throw new LogicException("Duplicate owner contribution [{$original->key}].");
        }

        if ($original->dependencies !== $contribution->dependencies) {
            throw new LogicException("Manifest and owner dependencies disagree [{$original->key}].");
        }
        $values = get_object_vars($original);

        foreach ([
            'label',
            'description',
            'permissions',
            'migrationPaths',
            'seeders',
            'panelId',
            'icon',
        ] as $field) {
            if ($original->displayName !== null && ($field === 'label' || ($field === 'icon' && $original->icon !== null))) {
                continue;
            }
            $values[$field] = $contribution->{$field};
        }
        $this->validated = false;
        $this->validatedEnabled = null;
        $this->definitions[$original->key] = new ModuleDefinition(...$values);
        $this->contributed[$original->key] = true;
    }

    public function all(): array
    {
        return $this->definitions;
    }

    public function commercial(): array
    {
        return array_filter($this->definitions, fn (ModuleDefinition $module): bool => $module->commercial);
    }

    public function options(): array
    {
        return array_map(fn (ModuleDefinition $module): string => $module->label, $this->commercial());
    }

    public function get(string $key): ModuleDefinition
    {
        $canonical = $this->aliases[$key] ?? $key;

        return $this->definitions[$canonical] ?? throw new InvalidArgumentException("Unknown module [{$key}].");
    }

    /** Commercial selection compatibility: infrastructure is never sold as a plan module. */
    public function resolve(array $keys): array
    {
        return $this->ordered($keys, false);
    }

    public function installationOrder(array $keys): array
    {
        return $this->ordered($keys, true);
    }

    /** Check every real module, including disabled modules. */
    public function validate(): void
    {
        if ($this->validated) {
            return;
        }

        $this->installationOrder(array_keys($this->definitions));
        $owned = [];

        foreach ($this->definitions as $module) {
            foreach ($module->hardDependencies() as $dependency) {
                if (array_diff($module->contexts, $this->get($dependency)->contexts) !== []) {
                    throw new LogicException("Incompatible dependency contexts [{$module->key}:{$dependency}].");
                }
            }

            foreach ($module->conflicts as $conflict) {
                $this->get($conflict);

                if ($this->get($conflict)->key === $module->key) {
                    throw new LogicException('A module cannot conflict with itself.');
                }
            }

            foreach ([
                'documentation',
                'configuration',
                'widgets',
                'surfaces',
            ] as $category) {
                foreach ($module->{$category} as $definition) {
                    $key = $category . ':' . $definition->key;

                    if (isset($owned[$key])) {
                        throw new LogicException("Duplicate {$category} contribution [{$definition->key}].");
                    }
                    $owned[$key] = $module->key;
                }
            }
        }
        $this->validated = true;
    }

    public function validateEnabled(array $enabled): void
    {
        $this->validate();

        if ($this->validatedEnabled === $enabled) {
            return;
        }

        $keys = array_values(array_unique(array_map(fn (string $key): string => $this->get($key)->key, $enabled)));

        foreach ($keys as $key) {
            $module = $this->get($key);

            foreach ($module->hardDependencies() as $dependency) {
                if (! in_array($this->get($dependency)->key, $keys, true)) {
                    throw new LogicException("Enabled module [{$key}] requires disabled module [{$dependency}].");
                }
            }

            foreach ($module->conflicts as $conflict) {
                if (in_array($this->get($conflict)->key, $keys, true)) {
                    throw new LogicException("Enabled modules conflict [{$key}:{$conflict}].");
                }
            }
        }

        $this->validatedEnabled = $enabled;
    }

    /** Returns a disable plan; never writes statuses or tenant data. */
    public function disablePlan(string $key, array $enabled, bool $cascade = false): array
    {
        $this->validateEnabled($enabled);
        $disabled = [$this->get($key)->key];

        do {
            $previous = $disabled;

            foreach ($enabled as $candidate) {
                $module = $this->get($candidate);
                $dependencies = array_map(fn (string $dependency): string => $this->get($dependency)->key, $module->hardDependencies());

                if (array_intersect($dependencies, $disabled) !== []) {
                    $disabled[] = $module->key;
                }
            }
            $disabled = array_values(array_unique($disabled));
        } while ($previous !== $disabled);

        if (! $cascade && count($disabled) > 1) {
            throw new LogicException('Disable would leave dependent modules active: ' . implode(', ', array_slice($disabled, 1)));
        }

        return array_reverse(array_values(array_intersect($this->installationOrder($enabled), $disabled)));
    }

    public function permissions(array $keys): array
    {
        $permissions = [];

        foreach ($this->resolve($keys) as $key) {
            $permissions = [
                ...$permissions,
                ...$this->get($key)->permissions,
            ];
        }

        return array_values(array_unique($permissions));
    }

    private function ordered(array $keys, bool $installation): array
    {
        $resolved = [];
        $visiting = [];
        $visit = function (string $key) use (&$visit, &$resolved, &$visiting, $installation): void {
            $module = $this->get($key);
            $key = $module->key;

            if (isset($resolved[$key])) {
                return;
            }

            if (isset($visiting[$key])) {
                throw new LogicException("Circular module dependency [{$key}].");
            }
            $visiting[$key] = true;

            foreach ($installation ? $module->hardDependencies() : $module->dependencies as $dependency) {
                $visit($dependency);
            }
            unset($visiting[$key]);
            $resolved[$key] = $key;
        };

        foreach ($keys as $key) {
            $visit($key);
        }

        return array_values($resolved);
    }
}
