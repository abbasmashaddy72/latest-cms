<?php

declare(strict_types=1);

namespace Modules\Filament\Concerns;

use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Facades\Filament;
use Modules\Base\Contracts\FeatureAccess;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\Filament\Composition\SurfaceComposer;
use Modules\Filament\Contracts\HasWidgetConfiguration;
use Modules\Filament\Widgets\WidgetCatalogue;
use Modules\Tenant\Exceptions\ModuleUnavailable;

trait AuthorizesWidget
{
    use HasWidgetShield {
        canView as private shieldCanView;
    }

    public static function canView(): bool
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if ($panel === null || ! (is_a(static::class, HasWidgetConfiguration::class, true)
            ? app(WidgetCatalogue::class)->allowsClass(static::class, $panel->getId())
            : app(SurfaceComposer::class)->allowsClass(static::class, $panel->getId(), 'widget'))) {
            return false;
        }

        return Filament::auth()
            ->check() && static::shieldCanView() && (! method_exists(static::class, 'canViewDomain') || static::canViewDomain());
    }

    public function mountAuthorizesWidget(): void
    {
        $this->authorizeAvailableWidget();
        abort_unless(static::canView(), 403);
    }

    public function hydrateAuthorizesWidget(): void
    {
        $this->authorizeAvailableWidget();
        abort_unless(static::canView(), 403);
    }

    protected static function getWidgetPermission(): ?string
    {
        return app(ModulePermissionCatalogue::class)->surfacePermission(static::class, 'widgets');
    }

    private function authorizeAvailableWidget(): void
    {
        if ($this instanceof HasWidgetConfiguration) {
            $this->authorizeWidgetConfiguration();

            return;
        }

        if (Filament::auth()->check()
            && ($module = app(FeatureAccess::class)->disabledClass(static::class, 'widget')) !== null) {
            throw new ModuleUnavailable($module);
        }
    }
}
