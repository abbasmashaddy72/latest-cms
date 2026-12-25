<?php

declare(strict_types=1);

namespace Modules\Filament\Central\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Filament\Concerns\AuthorizesPage;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Filament\Concerns\HasWidgetCatalogue;

class Dashboard extends BaseDashboard
{
    use AuthorizesPage;
    use HasNavigationTitle;
    use HasWidgetCatalogue;

    protected static ?int $navigationSort = -1;

    public static function canAccessDomain(): bool
    {
        return ! tenancy()->initialized;
    }

    public static function widgetCatalogueDefaults(): array
    {
        return static::widgetCatalogueAvailable();
    }

    public static function widgetCatalogueAvailable(): array
    {
        return self::catalogueClasses([
            'tenant_distribution',
            'developer_engineering_widget',
            'payment_health',
            'security_trends',
            'critical_incidents',
            'impersonation_activity',
            'support_ticket_stats',
        ]);
    }

    public static function getNavigationGroup(): ?string
    {
        return null;
    }

    public static function getNavigationLabel(): string
    {
        return __('navigations.labels.dashboard');
    }

    public function getWidgets(): array
    {
        return $this->configuredDashboardWidgets();
    }

    /** Preserve the original widget order while resolving implementations from owner manifests. */
    private static function catalogueClasses(array $keys): array
    {
        $registered = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            // Every registered widget is a surface. Dashboard catalogue metadata
            // is optional, so don't lose infrastructure widgets without "size".
            foreach ($module->surfaces as $surface) {
                if ($surface->kind === 'widget' && $surface->implementation !== null) {
                    $registered[$surface->key] = $surface->implementation;
                }
            }

            foreach ($module->widgets as $widget) {
                $registered[$widget->key] = $widget->capability;
            }
        }

        return array_values(array_filter(array_map(static fn (string $key): ?string => $registered[$key] ?? null, $keys)));
    }
}
