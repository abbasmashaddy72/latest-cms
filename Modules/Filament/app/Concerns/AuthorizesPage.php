<?php

declare(strict_types=1);

namespace Modules\Filament\Concerns;

use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Facades\Filament;
use Modules\Base\Contracts\FeatureAccess;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\Filament\Composition\SurfaceComposer;
use Modules\Tenant\Exceptions\ModuleUnavailable;

trait AuthorizesPage
{
    use HasPageShield {
        canAccess as private shieldCanAccess;
    }

    public static function shouldRegisterNavigation(array $parameters = []): bool
    {
        return static::canAccess($parameters) && parent::shouldRegisterNavigation($parameters);
    }

    public static function canAccess(array $parameters = []): bool
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        // Filament's Authenticate middleware has already verified the active
        // guard and user boundary. Shield owns the page permission check; do
        // not re-enter ActorAuthorizer (another Gate plus an active-user query)
        // on every navigation item and page lifecycle hook.
        return $panel !== null
            && Filament::auth()->check()
            && app(SurfaceComposer::class)->allowsClass(static::class, $panel->getId(), 'page')
            && static::allowsShieldPage($parameters)
            && (! method_exists(static::class, 'canAccessDomain') || static::canAccessDomain($parameters));
    }

    public function mountAuthorizesPage(): void
    {
        $this->authorizeAvailablePage();
        abort_unless(static::canAccess(), 403);
    }

    public function hydrateAuthorizesPage(): void
    {
        $this->authorizeAvailablePage();
        abort_unless(static::canAccess(), 403);
    }

    protected static function getPagePermission(): ?string
    {
        return app(ModulePermissionCatalogue::class)->surfacePermission(static::class, 'pages');
    }

    protected static function allowsShieldPage(array $parameters = []): bool
    {
        return static::getPagePermission() !== null && static::shieldCanAccess($parameters);
    }

    private function authorizeAvailablePage(): void
    {
        if (Filament::auth()->check()
            && ($module = app(FeatureAccess::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }
    }
}
