<?php

declare(strict_types=1);

namespace Modules\Base\Modules;

use InvalidArgumentException;

readonly class WidgetDefinition
{
    /** @param array<string, mixed> $properties @param list<string> $dashboards */
    public function __construct(public string $key, public string $label, public string $capability, public array $permissions, public array $panels, public array $filters = [], public string $size = 'medium', public int $refreshSeconds = 60, public int $cacheSeconds = 30, public string $version = '1.0.0', public array $properties = [], public array $dashboards = [])
    {
        ModuleDefinition::assertKey($key);

        if ($label === '' || $capability === '' || $permissions === [] || $panels === [] || ! in_array($size, [
            'small',
            'medium',
            'large',
        ], true) || $refreshSeconds < 1 || $cacheSeconds < 0) {
            throw new InvalidArgumentException('Widgets require a capability, permission, panel and bounded refresh metadata.');
        }

        foreach ([
            $permissions,
            $panels,
            $filters,
            $dashboards,
        ] as $values) {
            if (! array_is_list($values)) {
                throw new InvalidArgumentException('Widget metadata lists must be lists.');
            }

            foreach ($values as $value) {
                if (! is_string($value) || $value === '') {
                    throw new InvalidArgumentException('Widget metadata contains only nonempty strings.');
                }
            }
        }

        if (! preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
            throw new InvalidArgumentException('Widgets require a semantic version.');
        }
    }

    public function getLabel(): string
    {
        return str_contains($this->label, '::') ? __($this->label) : $this->label;
    }
}
