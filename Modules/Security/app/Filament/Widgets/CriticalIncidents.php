<?php

declare(strict_types=1);

namespace Modules\Security\Filament\Widgets;

use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Security\Services\SecurityAccess;

class CriticalIncidents extends SecurityTrends
{
    use HasWidgetShield;

    protected static string $permission = 'widget_CriticalIncidents';

    protected function getStats(): array
    {
        $this->authorizeQuery();
        $count = app(SecurityAccess::class)
            ->query()
            ->where('severity', 'critical')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('security_event_resolutions')->whereColumn('security_event_resolutions.security_event_id', 'security_events.id'))
            ->count();

        return [
            Stat::make(__('security::dashboard.widget.stats.critical_incidents.unresolved_critical_events.title'), $count)
                ->icon('heroicon-o-shield-exclamation')
                ->color($count > 0 ? 'danger' : 'success'),
        ];
    }
}
