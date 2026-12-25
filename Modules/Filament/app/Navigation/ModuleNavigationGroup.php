<?php

declare(strict_types=1);

namespace Modules\Filament\Navigation;

use Filament\Navigation\NavigationGroup;

/**
 * Respect Filament's rule that group and visible item icons cannot coexist.
 * Filament clones registered groups and attaches authorized items to the clone.
 */
class ModuleNavigationGroup extends NavigationGroup
{
    public function getIcon(): ?string
    {
        $icon = parent::getIcon();

        if (blank($icon)) {
            return null;
        }

        foreach ($this->getItems() as $item) {
            if (filled($item->getIcon()) || filled($item->getActiveIcon())) {
                return null;
            }
        }

        return $icon;
    }
}
