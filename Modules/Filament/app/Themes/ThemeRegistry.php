<?php

declare(strict_types=1);

namespace Modules\Filament\Themes;

use InvalidArgumentException;

class ThemeRegistry
{
    private ?array $appearances = null;

    private array $themes = [
        'professional_blue' => [
            'label' => 'Professional Blue',
            'primary' => '#2563eb',
            'mode' => 'system',
        ],
        'emerald' => [
            'label' => 'Emerald',
            'primary' => '#047857',
            'mode' => 'system',
        ],
        'indigo' => [
            'label' => 'Indigo',
            'primary' => '#4f46e5',
            'mode' => 'system',
        ],
        'slate' => [
            'label' => 'Slate',
            'primary' => '#606060',
            'mode' => 'system',
        ],
        'warm' => [
            'label' => 'Warm',
            'primary' => '#b45309',
            'mode' => 'system',
        ],
        'ocean' => [
            'label' => 'Ocean Teal',
            'primary' => '#0f766e',
            'mode' => 'system',
        ],
        'royal' => [
            'label' => 'Royal Blue',
            'primary' => '#1d4ed8',
            'mode' => 'system',
        ],
        'violet' => [
            'label' => 'Violet',
            'primary' => '#7c3aed',
            'mode' => 'system',
        ],
        'rose' => [
            'label' => 'Rose',
            'primary' => '#be185d',
            'mode' => 'system',
        ],
        'ruby' => [
            'label' => 'Ruby',
            'primary' => '#be123c',
            'mode' => 'system',
        ],
        'copper' => [
            'label' => 'Copper',
            'primary' => '#c2410c',
            'mode' => 'system',
        ],
        'forest' => [
            'label' => 'Forest',
            'primary' => '#166534',
            'mode' => 'system',
        ],
        'cyan' => [
            'label' => 'Cyan',
            'primary' => '#0e7490',
            'mode' => 'system',
        ],
        'plum' => [
            'label' => 'Plum',
            'primary' => '#86198f',
            'mode' => 'system',
        ],
        'graphite' => [
            'label' => 'Graphite',
            'primary' => '#41424C',
            'mode' => 'system',
        ],
        'dracula' => [
            'label' => 'Dracula',
            'primary' => '#9580ff',
            'mode' => 'dark',
        ],
        'nord' => [
            'label' => 'Nord',
            'primary' => '#88c0d0',
            'mode' => 'system',
        ],
        'sunset' => [
            'label' => 'Sunset',
            'primary' => '#f97316',
            'mode' => 'system',
        ],
        'dark' => [
            'label' => 'Dark',
            'primary' => '#6366f1',
            'mode' => 'dark',
        ],
    ];

    public function all(): array
    {
        return $this->themes;
    }

    public function appearances(): array
    {
        return $this->appearances ??= json_decode(file_get_contents(__DIR__ . '/../../resources/css/themes/catalogue.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function appearanceOptions(): array
    {
        return array_map(static fn (array $appearance): string => $appearance['label'], $this->appearances());
    }

    public function resolveAppearance(?string $key): string
    {
        $key = match ($key) {
            'eclipse', 'kinetics' => 'platform-default',
            'vellum', 'qt5' => 'press-vellum',
            'glass', 'cyber-glass' => 'liquid-glass',
            default => $key,
        };

        return isset($this->appearances()[$key ?? '']) ? $key : 'platform-default';
    }

    public function assets(string $appearance): array
    {
        $selected = $this->appearances()[$this->resolveAppearance($appearance)]['asset'];

        return array_values(array_unique([
            'Modules/Filament/resources/css/theme.css',
            $selected,
            'Modules/Filament/resources/css/compact.css',
        ]));
    }

    public function get(string $key): array
    {
        return $this->themes[$key] ?? throw new InvalidArgumentException('Unknown theme key.');
    }

    public function register(string $key, array $tokens): void
    {
        if (! preg_match('/^#[0-9a-f]{6}$/iD', $tokens['primary'] ?? '') || ! in_array($tokens['mode'] ?? null, [
            'light',
            'dark',
            'system',
        ], true)) {
            throw new InvalidArgumentException('Theme tokens must use a valid colour and appearance.');
        }
        $this->themes[$key] = $tokens;
    }
}
