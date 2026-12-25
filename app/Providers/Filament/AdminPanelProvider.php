<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use LaraZeus\SpatieTranslatable\SpatieTranslatablePlugin;
use Modules\CMS\Auth\CMSPanelLogin;
use Modules\CMS\Http\Middleware\InitializeWebsiteContext;
use Modules\CMS\Plugins\CMSPlugin;
use Modules\Filament\Navigation\ModuleNavigationGroups;
use Modules\Filament\Plugins\FilamentPlugin;
use Modules\IAM\Plugins\IAMPlugin;
use Modules\Security\Plugins\SecurityPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('cms')
            ->path('admin')
            ->databaseTransactions()
            ->login(CMSPanelLogin::class)
            ->passwordReset()
            ->authGuard('web')
            ->pages([Dashboard::class])
            ->navigationGroups(ModuleNavigationGroups::order([
                SecurityPlugin::navigationGroup('firewall', title: true),
                CMSPlugin::navigationGroup('content_management', title: true),
                CMSPlugin::navigationGroup('blog_management', title: true),
                CMSPlugin::navigationGroup('general_settings', title: true),
                IAMPlugin::navigationGroup('user_management', title: true),
                IAMPlugin::navigationGroup('access_management', title: true),
            ]))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                InitializeWebsiteContext::class,
            ], isPersistent: true)
            ->authMiddleware([Authenticate::class], isPersistent: true)
            ->plugins([
                SpatieTranslatablePlugin::make()->defaultLocales(['en']),
                FilamentPlugin::make(),
                ...(class_exists(SecurityPlugin::class) ? [SecurityPlugin::make()] : []),
                CMSPlugin::make(),
                IAMPlugin::make(),
            ]);
    }
}
