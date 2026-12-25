<?php

declare(strict_types=1);

namespace Modules\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Modules\Filament\Pages\WidgetCatalogue;
use Modules\Filament\Widgets\DashboardComposition;

trait HasWidgetCatalogue
{
    use ArrangesStatWidgets;

    public static function widgetCatalogueId(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    public static function widgetCatalogueLabel(): string
    {
        $label = static::getNavigationLabel();

        if (mb_strtolower(trim($label)) !== 'dashboard') {
            return $label;
        }

        $group = static::getNavigationGroup();

        if (is_string($group) && trim($group) !== '') {
            return trim($group) . ' ' . $label;
        }

        return match (Filament::getCurrentOrDefaultPanel()?->getId()) {
            'central', 'insure360' => 'Main Dashboard',
            'portal' => 'Portal Dashboard',
            default => $label,
        };
    }

    /** Widgets displayed by default, in the dashboard's original order. */
    public static function widgetCatalogueDefaults(): array
    {
        return [];
    }

    /** Additional assignable widgets may be declared without changing the default layout. */
    public static function widgetCatalogueAvailable(): array
    {
        return static::widgetCatalogueDefaults();
    }

    /** @return array<string, array{label:string, defaults:array, available:array, parameters?:array}> */
    public static function widgetCatalogueDefinitions(): array
    {
        return [static::widgetCatalogueId() => [
            'label' => static::widgetCatalogueLabel(),
            'defaults' => static::widgetCatalogueDefaults(),
            'available' => static::widgetCatalogueAvailable(),
        ]];
    }

    protected function configuredDashboardWidgets(): array
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if ($panel === null) {
            return [];
        }

        return app(DashboardComposition::class)->widgetsForDashboard(
            $panel->getId(),
            static::widgetCatalogueId(),
            static::widgetCatalogueDefaults(),
            static::widgetCatalogueAvailable(),
        );
    }

    protected function widgetCatalogueHeaderActions(): array
    {
        return WidgetCatalogue::canAccess() ? [
            Action::make('manageWidgets')
                ->label(__('filament-infrastructure::actions.manage_widgets'))
                ->icon('heroicon-o-squares-2x2')
                ->url(WidgetCatalogue::getUrl(['dashboard' => static::widgetCatalogueId()])),
        ] : [];
    }

    protected function getHeaderActions(): array
    {
        return $this->widgetCatalogueHeaderActions();
    }
}
