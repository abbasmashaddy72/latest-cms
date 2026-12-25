<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Developer\Models\Issue;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Filament\Concerns\AuthorizesWidget;
use Throwable;

class EngineeringOverview extends StatsOverviewWidget
{
    use AuthorizesWidget;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    public static function canViewDomain(): bool
    {
        return app(DeveloperAccess::class)->allows();
    }

    protected function getStats(): array
    {
        abort_unless(self::canView(), 403);
        app(DeveloperAccess::class)->authorize();

        try {
            $totals = Issue::query()
                ->whereNotIn('status', ['fixed', 'ignored'])
                ->selectRaw("COUNT(*) AS unresolved, SUM(CASE WHEN severity = 'critical' THEN 1 ELSE 0 END) AS critical, SUM(CASE WHEN kind = 'performance' THEN 1 ELSE 0 END) AS performance")
                ->first();

            return [
                Stat::make(__('developer::dashboard.widget.stats.engineering_overview.unresolved_incidents.title'), (int) $totals->getAttribute('unresolved'))
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->color('warning')
                    ->description(__('developer::dashboard.widget.stats.engineering_overview.unresolved_incidents.description')),
                Stat::make(__('developer::dashboard.widget.stats.engineering_overview.critical_incidents.title'), (int) $totals->getAttribute('critical'))
                    ->icon('heroicon-o-exclamation-triangle')
                    ->color('danger'),
                Stat::make(__('developer::dashboard.widget.stats.engineering_overview.performance_incidents.title'), (int) $totals->getAttribute('performance'))
                    ->icon('heroicon-o-bolt')
                    ->color('info')
                    ->description(__('developer::dashboard.widget.stats.engineering_overview.performance_incidents.description')),
            ];
        } catch (Throwable) {
            return [
                Stat::make(__('developer::dashboard.widget.stats.engineering_overview.incident_metrics.title'), __('developer::dashboard.unavailable'))
                    ->icon('heroicon-o-question-mark-circle')
                    ->color('gray')
                    ->description(__('developer::dashboard.widget.stats.engineering_overview.incident_metrics.description')),
            ];
        }
    }
}
