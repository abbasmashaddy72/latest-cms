<?php

declare(strict_types=1);

namespace Modules\Filament\Plugins\Concerns;

use Filament\Navigation\NavigationGroup;
use InvalidArgumentException;
use Modules\Filament\Navigation\ModuleNavigationGroup;

trait HasModuleNavigationGroups
{
    /** Translated titles are useful for ordering; objects retain supported group icons. */
    public static function navigationGroup(string $name, bool $title = false): NavigationGroup|string
    {
        $definition = static::navigationGroupDefinitions()[$name] ?? null;

        if ($definition === null) {
            throw new InvalidArgumentException('Unknown navigation group [' . $name . '] for ' . static::class);
        }

        [$translation, $icon] = $definition;

        if ($title) {
            return __($translation);
        }

        return ModuleNavigationGroup::make()
            ->label(fn (): string => __($translation))
            ->icon($icon);
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    protected static function navigationGroupDefinitions(): array
    {
        return [];
    }
}
