<?php

declare(strict_types=1);

namespace Modules\Filament\CMS\Pages;

use Filament\Facades\Filament;
use Modules\Filament\Pages\AbstractChangelogPage;

class Changelog extends AbstractChangelogPage
{
    public string $activeTab = 'cms';

    public bool $showTabs = false;

    public static function canAccess(): bool
    {
        return Filament::auth()->check();
    }
}
