<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Filament\Facades\Filament;
use Filament\Panel;
use LogicException;
use Modules\Filament\Contracts\PermissionDiscovery;

/** Read-only planning from Shield discovery; no grants or writes. */
class ShieldPermissionDiscovery implements PermissionDiscovery
{
    public function __construct(private ShieldPermissionCatalogue $catalogue) {}

    /**
     * @param list<string> $modules
     * @return list<string>
     */
    public function forPanel(Panel $panel, array $modules): array
    {
        Filament::setCurrentPanel($panel);
        $names = [];
        $selected = array_fill_keys($modules, true);
        $resources = FilamentShield::getResources() ?? [];
        $pages = FilamentShield::getPages() ?? [];
        $widgets = FilamentShield::getWidgets() ?? [];

        foreach ($resources as $resource) {
            $class = $resource['resourceFqcn'];
            $module = $this->catalogue->moduleFor($class);

            if ($module === null || ! isset($selected[$module])) {
                continue;
            }

            if ($this->catalogue->usesCustomAccess($class, 'resources')) {
                continue;
            }

            $declared = $this->catalogue->resourceDefinition($class);

            if ($declared !== null) {
                $runtimePrefixes = $this->catalogue->runtimeResourcePrefixes($class);
                $declaredPrefixes = $this->catalogue->resourcePrefixes($class, $declared);
                $activePrefixes = $runtimePrefixes === []
                    ? $declaredPrefixes
                    : array_values(array_intersect($declaredPrefixes, $runtimePrefixes));
                $names = [
                    ...$names,
                    ...$this->catalogue->resourcePermissions($class, [...$declared, 'prefixes' => $activePrefixes]),
                ];

                continue;
            }

            throw new LogicException("Resource [{$class}] needs a permission definition in its module.json.");
        }

        foreach ($pages as $permission => $page) {
            $module = $this->catalogue->moduleFor($page['pageFqcn']);

            if ($module !== null && isset($selected[$module])) {
                if ($this->catalogue->usesCustomAccess($page['pageFqcn'], 'pages')) {
                    continue;
                }
                $definition = $this->catalogue->definition($page['pageFqcn'], 'pages');

                if ($definition === null) {
                    throw new LogicException("Page [{$page['pageFqcn']}] needs a permission definition in its module.json.");
                }

                $names = [...$names, ...$this->catalogue->names($definition)];
            }
        }

        foreach ($widgets as $permission => $widget) {
            $module = $this->catalogue->moduleFor($widget['widgetFqcn']);

            if ($module !== null && isset($selected[$module])) {
                $definition = $this->catalogue->definition($widget['widgetFqcn'], 'widgets');

                if ($definition === null) {
                    throw new LogicException("Widget [{$widget['widgetFqcn']}] needs a permission definition in its module.json.");
                }

                $names = [...$names, ...$this->catalogue->names($definition)];
            }
        }

        foreach ($modules as $module) {
            $names = [...$names, ...$this->catalogue->customForPanelAndModule($panel->getId(), $module)];
        }

        return array_values(array_unique($names));
    }
}
