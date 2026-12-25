<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Pages;

use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Developer\Services\ModuleInventory;
use Modules\Tenant\Exceptions\ModuleUnavailable;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

class ModuleInspector extends Page
{
    use HasPageShield {
        canAccess as private shieldCanAccess;
    }

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected string $view = 'developer::filament.modules';

    public static function shouldRegisterNavigation(): bool
    {
        // Technical inventory remains reachable by URL, but commercial module
        // controls now have a dedicated central catalogue and dependency view.
        return false;
    }

    public static function canAccess(): bool
    {
        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') !== null) {
            return false;
        }

        if (! Filament::auth()->check() || ! static::shieldCanAccess()) {
            return false;
        }

        return app(DeveloperAccess::class)->allows();
    }

    public static function getNavigationGroup(): ?string
    {
        return __('developer::navigations.groups.engineering');
    }

    public function mount(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        app(DeveloperAccess::class)->authorize();
    }

    public function hydrate(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        $this->mount();
    }

    public function getTitle(): string
    {
        return __('developer::navigations.labels.module_inspector');
    }

    protected function getViewData(): array
    {
        $this->mount();

        return ['inventory' => app(ModuleInventory::class)->snapshot()];
    }
}
