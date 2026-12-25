<?php

declare(strict_types=1);

namespace Modules\Filament\Panel;

use Awcodes\LightSwitch\LightSwitchPlugin;
use Filament\AvatarProviders\UiAvatarsProvider;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\BunnyFontProvider;
use Filament\FontProviders\LocalFontProvider;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use LaraZeus\SpatieTranslatable\SpatieTranslatablePlugin;
use Modules\Filament\Avatars\InitialsAvatarProvider;
use Modules\Filament\Themes\ThemeRegistry;
use Modules\Filament\Themes\ThemeService;
use SolutionForest\FilamentSimpleLightBox\SimpleLightBoxPlugin;
use Yebor974\Filament\RenewPassword\RenewPasswordPlugin;

class PanelDefaults
{
    public function configure(Panel $panel): void
    {
        $local = app()->environment('local', 'testing');

        $panel->font('roboto', provider: $local ? LocalFontProvider::class : BunnyFontProvider::class)
            ->defaultAvatarProvider($local ? InitialsAvatarProvider::class : UiAvatarsProvider::class)
            ->maxContentWidth('full')
            ->globalSearch(false)
            ->topNavigation(false)
            ->sidebarCollapsibleOnDesktop()
            ->viteTheme($this->assets())
            ->colors($this->colors())
            ->plugins([
                LightSwitchPlugin::make(),
                SpatieTranslatablePlugin::make()->defaultLocales(array_keys(config('laravellocalization.supportedLocales'))),
                new RenewPasswordPlugin,
                SimpleLightBoxPlugin::make(),
            ])
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => Blade::render('@livewire(\'filament-infrastructure.key-value-modal\')'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => $this->hasGlassEffects() ? view('filament-infrastructure::themes.cyber.styles')->render() : '')
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => $this->hasGlassEffects()
                ? view('filament-infrastructure::themes.cyber.background-glow')->render() . view('filament-infrastructure::themes.cyber.svg-filter')->render()
                : '')
            ->readOnlyRelationManagersOnResourceViewPagesByDefault(false)
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament-infrastructure::filament.footer.loading-indicator')->render())
            ->emailVerification()
            ->databaseNotifications()
            ->databaseNotificationsPolling('45s')
            ->databaseTransactions()
            ->defaultThemeMode(ThemeMode::Light)
            ->spa();
    }

    public function colors(): array
    {
        return collect(config('custom.color', []))
            ->map(fn (string $color): string|array => str_starts_with($color, '#') || ! defined("Filament\\Support\\Colors\\Color::{$color}") ? $color : constant("Filament\\Support\\Colors\\Color::{$color}"))
            ->all();
    }

    public function assets(): array
    {
        return request()->hasSession() ? app(ThemeService::class)->assets() : [
            ...app(ThemeRegistry::class)->assets('platform-default'),
            'Modules/Filament/resources/js/scroll-fix.js',
            'Modules/Filament/resources/js/custom.js',
        ];
    }

    private function hasGlassEffects(): bool
    {
        return request()->hasSession() && in_array(app(ThemeService::class)->appearance(), ['liquid-glass'], true);
    }
}
