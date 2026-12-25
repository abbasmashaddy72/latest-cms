<?php

declare(strict_types=1);

namespace Modules\Filament\Insure360\Pages;

use Filament\Facades\Filament;
use Modules\Filament\Pages\AbstractChangelogPage;

class Changelog extends AbstractChangelogPage
{
    public string $activeTab = 'insure360';

    public bool $showTabs = false;

    public static function canAccess(): bool
    {
        return tenancy()->initialized && Filament::auth()->check();
    }
}
