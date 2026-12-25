<?php

declare(strict_types=1);

namespace Modules\CMS\Plugins;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Modules\Filament\Navigation\ModuleNavigationGroups;
use Modules\Filament\Plugins\Concerns\HasModuleNavigationGroups;
use Modules\Filament\Plugins\Concerns\HasPluginPanel;

class CMSPlugin implements Plugin
{
    use HasModuleNavigationGroups;
    use HasPluginPanel;

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }

    public function getId(): string
    {
        return 'cms-plugin';
    }

    public function register(Panel $panel): void
    {
        $this->rememberPanel($panel);
        ModuleNavigationGroups::register($panel, [
            static::navigationGroup('content_management'),
            static::navigationGroup('blog_management'),
            static::navigationGroup('general_settings'),
        ]);

        $panel->discoverPages(in: module_path('CMS', 'app/Filament/Pages'), for: 'Modules\CMS\Filament\Pages')
            ->discoverResources(in: module_path('CMS', 'app/Filament/Resources'), for: 'Modules\CMS\Filament\Resources')
            ->discoverWidgets(in: module_path('CMS', 'app/Filament/Widgets'), for: 'Modules\CMS\Filament\Widgets');
    }

    public function boot(Panel $panel): void {}

    /** @return array<string, array{0: string, 1: string|null}> */
    protected static function navigationGroupDefinitions(): array
    {
        return [
            'content_management' => ['cms::navigations.groups.content_management', 'tabler-file-text'],
            'blog_management' => ['cms::navigations.groups.blog_management', 'tabler-notes'],
            'general_settings' => ['cms::navigations.groups.general_settings', 'tabler-settings'],
        ];
    }
}
