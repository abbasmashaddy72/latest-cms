<?php

declare(strict_types=1);

namespace Modules\Developer\Plugins;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Modules\Filament\Navigation\ModuleNavigationGroups;
use Modules\Filament\Plugins\Concerns\HasModuleNavigationGroups;
use Modules\Filament\Plugins\Concerns\HasPluginPanel;
use Modules\Base\Contracts\ModuleAccess;

class DeveloperPlugin implements Plugin
{
    use HasModuleNavigationGroups;
    use HasPluginPanel;

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'developer-plugin';
    }

    public function register(Panel $panel): void
    {
        $this->rememberPanel($panel);

        if (! $this->isCentralPanel($panel) || ! app(ModuleAccess::class)->decide('developer')->allowed()) {
            return;
        }

        ModuleNavigationGroups::register($panel, [static::navigationGroup('engineering')]);

        $panel->discoverPages(
            in: module_path('Developer', 'app/Filament/Central/Pages'),
            for: 'Modules\\Developer\\Filament\\Central\\Pages',
        )
            ->discoverResources(
                in: module_path('Developer', 'app/Filament/Central/Resources'),
                for: 'Modules\\Developer\\Filament\\Central\\Resources',
            );
    }

    public function boot(Panel $panel): void {}

    /** @return array<string, array{0: string, 1: string|null}> */
    protected static function navigationGroupDefinitions(): array
    {
        return ['engineering' => ['developer::navigations.groups.engineering', 'tabler-tool']];
    }
}
