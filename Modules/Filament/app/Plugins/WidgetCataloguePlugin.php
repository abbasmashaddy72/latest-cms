<?php

declare(strict_types=1);

namespace Modules\Filament\Plugins;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Modules\Filament\Navigation\ModuleNavigationGroups;
use Modules\Filament\Pages\WidgetCatalogue;
use Modules\Filament\Plugins\Concerns\HasPluginPanel;

class WidgetCataloguePlugin implements Plugin
{
    use HasPluginPanel;

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'shared-widget-catalogue';
    }

    public function register(Panel $panel): void
    {
        $this->rememberPanel($panel);

        if ($this->isTenantWorkspacePanel($panel)) {
            ModuleNavigationGroups::register($panel, []);
        }

        // The catalogue resolves widgets per dashboard. Registering every widget
        // on the panel leaks unrelated modules into Filament's default dashboard.
        $panel->pages([WidgetCatalogue::class]);
    }

    public function boot(Panel $panel): void {}
}
