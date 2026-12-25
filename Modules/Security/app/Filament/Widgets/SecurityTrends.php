<?php

declare(strict_types=1);

namespace Modules\Security\Filament\Widgets;

use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Security\Services\SecurityAccess;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

class SecurityTrends extends StatsOverviewWidget
{
    use HasWidgetShield;

    protected static bool $isLazy = false;

    protected static string $permission = 'widget_SecurityTrends';

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'widget') !== null) {
            return false;
        }

        return app(SecurityAccess::class)->allows(static::$permission) && app(SecurityAccess::class)->allows('view_security_events');
    }

    public function mount(): void
    {
        $this->authorizeQuery();
    }

    public function hydrate(): void
    {
        $this->authorizeQuery();
    }

    public function drillDown(int $eventId): array
    {
        $this->authorizeQuery();
        $event = app(SecurityAccess::class)->event($eventId);

        return [
            'id' => $event->id,
            'event_type' => $event->event_type,
            'severity' => $event->severity,
        ];
    }

    protected function authorizeQuery(): void
    {
        abort_unless(static::canView(), 403);
    }

    protected function getCachedStats(): array
    {
        $this->authorizeQuery();

        return parent::getCachedStats();
    }

    protected function getStats(): array
    {
        $this->authorizeQuery();
        $today = today()->toImmutable();
        $query = app(SecurityAccess::class)->query()->whereBetween('created_at', [$today->subDays(6), $today->endOfDay()]);

        $columns = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $date = $today->subDays($offset);
            $column = 'day_' . $offset;
            $columns[] = $column;
            $query->selectRaw('count(case when created_at between ? and ? then 1 end) as ' . $column, [$date, $date->endOfDay()]);
        }

        $counts = $query->toBase()->first();
        $days = array_map(fn (string $column): int => (int) ($counts->{$column} ?? 0), $columns);

        return [
            Stat::make(__('security::dashboard.widget.stats.security_trends.events_seven_days.title'), array_sum($days))
                ->icon('heroicon-o-shield-check')
                ->color('info')
                ->chart(array_map(floatval(...), $days)),
        ];
    }
}
