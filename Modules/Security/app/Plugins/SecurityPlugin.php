<?php

declare(strict_types=1);

namespace Modules\Security\Plugins;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Filament\Navigation\ModuleNavigationGroups;
use Modules\Filament\Plugins\Concerns\HasModuleNavigationGroups;
use Modules\Filament\Plugins\Concerns\HasPluginPanel;
use Modules\Security\Services\ActiveImpersonation;

class SecurityPlugin implements Plugin
{
    use HasModuleNavigationGroups;
    use HasPluginPanel;

    public static function make(): self
    {
        return app(self::class);
    }

    public function getId(): string
    {
        return 'security-operations';
    }

    public function register(Panel $panel): void
    {
        $this->rememberPanel($panel);
        ModuleNavigationGroups::register($panel, [static::navigationGroup('firewall')]);

        if ($this->isCentralPanel($panel) && app(ModuleAccess::class)->decide('security', new ExecutionContext)->allowed()) {
            $panel->discoverResources(in: module_path('Security', 'app/Filament/Central/Resources'), for: 'Modules\Security\Filament\Central\Resources')
                ->discoverPages(in: module_path('Security', 'app/Filament/Central/Pages'), for: 'Modules\Security\Filament\Central\Pages');
        }

        if ($panel->getAuthGuard() === 'tenant') {
            $panel->renderHook(PanelsRenderHook::TOPBAR_BEFORE, function (): View|string {
                $lease = app(ActiveImpersonation::class)->current();

                return $lease ? view('security::filament.impersonation-banner', compact('lease')) : '';
            });
        }
    }

    public function boot(Panel $panel): void {}

    /** @return array<string, array{0: string, 1: string|null}> */
    protected static function navigationGroupDefinitions(): array
    {
        return ['firewall' => ['security::navigations.groups.firewall', 'tabler-shield-lock']];
    }
}
