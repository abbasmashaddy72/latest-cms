<?php

declare(strict_types=1);

namespace Modules\Security\Filament\Widgets;

use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Security\Services\SecurityAccess;

class ImpersonationActivity extends SecurityTrends
{
    use HasWidgetShield;

    protected static string $permission = 'widget_ImpersonationActivity';

    protected function getStats(): array
    {
        $this->authorizeQuery();

        return [
            Stat::make(__('security::dashboard.widget.stats.impersonation_activity.starts_seven_days.title'), app(SecurityAccess::class)
                ->query()
                ->where('event_type', 'impersonation.started')
                ->where('created_at', '>=', now()->subDays(7))
                ->count())
                ->icon('heroicon-o-user-circle')
                ->color('warning'),
        ];
    }
}
