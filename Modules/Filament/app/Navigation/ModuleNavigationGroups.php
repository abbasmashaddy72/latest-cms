<?php

declare(strict_types=1);

namespace Modules\Filament\Navigation;

use Filament\Navigation\NavigationGroup;
use Filament\Panel;

class ModuleNavigationGroups
{
    /**
     * @param list<string|NavigationGroup> $groups
     * @return array<string, NavigationGroup>
     */
    public static function order(array $groups): array
    {
        $ordered = [];

        foreach ($groups as $group) {
            $navigationGroup = is_string($group)
                ? NavigationGroup::make()->label($group)
                : $group;

            $label = $navigationGroup->getLabel();

            if (! is_string($label) || trim($label) === '') {
                continue;
            }

            $ordered[$label] = $navigationGroup;
        }

        return $ordered;
    }

    /**
     * @param list<NavigationGroup> $groups
     */
    public static function register(Panel $panel, array $groups): void
    {
        $ordered = $panel->getNavigationGroups();

        foreach ($groups as $group) {
            $label = $group->getLabel();

            if (! is_string($label) || ! array_key_exists($label, $ordered)) {
                continue;
            }

            $ordered[$label] = $group;
        }

        $panel->navigationGroups($ordered);
    }
}
