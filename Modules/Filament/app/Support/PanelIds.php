<?php

declare(strict_types=1);

namespace Modules\Filament\Support;

use Filament\Facades\Filament;
use Filament\Panel;

/** Stable identifiers used in routes, persisted entitlements and external links. */
class PanelIds
{
    public const CENTRAL = 'central';

    public const CMS = 'cms';

    public const TENANT = 'insure360';

    /** @return array<string> */
    public static function forGuard(string $guard): array
    {
        return array_keys(array_filter(Filament::getPanels(), fn (Panel $panel): bool => $panel->getAuthGuard() === $guard));
    }
}
