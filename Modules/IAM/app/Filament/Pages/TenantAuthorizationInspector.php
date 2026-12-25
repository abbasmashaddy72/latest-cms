<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Pages;

use Filament\Facades\Filament;
use Modules\IAM\Authorization\ImpersonationInspectorAccess;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

class TenantAuthorizationInspector extends AuthorizationInspector
{
    public static function canAccess(): bool
    {
        return tenancy()->initialized
            && Filament::getCurrentOrDefaultPanel()?->getAuthGuard() === 'tenant'
            && Filament::auth()->check()
            && app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') === null
            && app(ImpersonationInspectorAccess::class)->allows();
    }

    public function getTitle(): string
    {
        return __('iam::navigations.permission_inspector');
    }
}
