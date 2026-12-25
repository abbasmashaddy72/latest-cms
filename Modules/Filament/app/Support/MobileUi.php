<?php

declare(strict_types=1);

namespace Modules\Filament\Support;

use Detection\MobileDetect;
use Filament\Panel;

/** Central configuration for the internal, package-free mobile panel UI. */
final class MobileUi
{
    public static function enabledFor(Panel $panel): bool
    {
        if (config('filament-infrastructure.mobile_ui.enabled') === false) {
            return false;
        }

        $panels = config('filament-infrastructure.mobile_ui.panels', []);

        return $panels === [] || in_array($panel->getId(), $panels, true);
    }

    public static function isMobile(): bool
    {
        $userAgent = request()->userAgent();
        if (! filled($userAgent)) {
            return false;
        }
        $detector = new MobileDetect;
        $detector->setUserAgent($userAgent);

        return $detector->isMobile();
    }

    public static function deviceDefaultsEnabled(?Panel $panel = null): bool
    {
        $override = config('filament-infrastructure.mobile_ui.enabled');

        return ($panel === null || self::enabledFor($panel)) && ($override ?? self::isMobile());
    }

    public static function hasQuickCreate(Panel $panel): bool
    {
        return self::enabledFor($panel)
            && in_array($panel->getId(), config('filament-infrastructure.mobile_ui.quick_create_panels', []), true);
    }

    /** @return array<int, array{label: string, url: string, icon?: string, active_path?: string, position?: string}> */
    public static function additionalItems(Panel $panel, string $position = 'before'): array
    {
        $configured = config('filament-infrastructure.mobile_ui.items', []);

        $items = [...($configured['*'] ?? []), ...($configured[$panel->getId()] ?? [])];

        return array_values(array_filter($items, static fn (array $item): bool => ($item['position'] ?? 'before') === $position));
    }
}
