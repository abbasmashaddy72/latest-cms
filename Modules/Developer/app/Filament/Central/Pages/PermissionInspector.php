<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Pages;

use Modules\Developer\Services\DeveloperAccess;
use Modules\IAM\Filament\Pages\AuthorizationInspector;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

class PermissionInspector extends AuthorizationInspector
{
    protected static ?int $navigationSort = 19;

    public static function canAccess(): bool
    {
        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') !== null) {
            return false;
        }

        return app(DeveloperAccess::class)->allows() && parent::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        return __('developer::navigations.groups.engineering');
    }
}
