<?php

declare(strict_types=1);

namespace Modules\Filament\Plugins;

use Filament\Actions\Action;
use Filament\Contracts\Plugin;
use Filament\Enums\UserMenuPosition;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Modules\Filament\Navigation\ModuleNavigationGroups;
use Modules\Filament\Pages\PlatformSettings;
use Modules\Filament\Pages\Theme;
use Modules\Filament\Plugins\Concerns\HasModuleNavigationGroups;
use Modules\Filament\Plugins\Concerns\HasPluginPanel;
use Modules\Filament\Support\MobileUi;
use Modules\Filament\Support\PanelIds;

/** Filament module-owned central resources; no tenant resource leakage. */
class FilamentPlugin implements Plugin
{
    use HasModuleNavigationGroups;
    use HasPluginPanel;

    public static function make(): self
    {
        return new self;
    }

    public function getId(): string
    {
        return 'filament-infrastructure';
    }

    public function register(Panel $panel): void
    {
        $this->rememberPanel($panel);
        $panel->renderHook(
            config('cookie-consent.position') === 'start' ? PanelsRenderHook::BODY_START : PanelsRenderHook::BODY_END,
            fn (): View => view('cookie-consent::index', ['useFilamentButtons' => true]),
        )
            ->userMenu(position: UserMenuPosition::Topbar)
            ->userMenuItems([
                [
                    Action::make('theme')
                        ->label(__('filament-infrastructure::actions.filament_theme_label'))
                        ->url(fn (): string => Theme::getUrl())
                        ->icon('heroicon-o-swatch'),
                ],
                [
                    Action::make('zoom_modal')
                        ->label(__('filament-infrastructure::actions.filament_zoom_label'))
                        ->icon('heroicon-o-magnifying-glass-plus')
                        ->modalHeading(__('filament-infrastructure::actions.modal.filament_zoom_heading'))
                        ->modalWidth('sm')
                        ->modalContent(function (): View {
                            $panel = Filament::getCurrentOrDefaultPanel();
                            $guard = $panel?->getAuthGuard() ?? config('auth.defaults.guard', 'web');
                            $actorId = auth($guard)->id();
                            $context = false ? (string) null : 'central';

                            return view('filament-infrastructure::components.panel-zoom-controls', ['storageKey' => hash('sha256', $context . ':' . $guard . ':' . $actorId)]);
                        })
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel(__('filament-infrastructure::actions.modal.close')),
                ],
            ])
            ->pages([Theme::class, PlatformSettings::class]);
        if (MobileUi::enabledFor($panel)) {
            $panel->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament-infrastructure::mobile.styles'))
                ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament-infrastructure::mobile.bottom-navigation'));
        }

        ModuleNavigationGroups::register($panel, [static::navigationGroup('masters')]);

        if ($this->isCentralPanel($panel)) {
            $panel->discoverResources(in: module_path('Filament', 'app/Central/Resources'), for: 'Modules\Filament\Central\Resources')
                ->discoverPages(in: module_path('Filament', 'app/Central/Pages'), for: 'Modules\Filament\Central\Pages');
        } elseif ($this->isTenantWorkspacePanel($panel)) {
            $panel->discoverPages(in: module_path('Filament', 'app/Insure360/Pages'), for: 'Modules\Filament\Insure360\Pages');
        } elseif ($panel->getId() === PanelIds::CMS) {
            $panel->discoverPages(in: module_path('Filament', 'app/CMS/Pages'), for: 'Modules\Filament\CMS\Pages');
        }
    }

    public function boot(Panel $panel): void {}

    /** @return array<string, array{0: string, 1: string|null}> */
    protected static function navigationGroupDefinitions(): array
    {
        return ['masters' => ['navigations.groups.masters', 'tabler-database']];
    }
}
