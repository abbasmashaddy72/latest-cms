<?php

declare(strict_types=1);

namespace Modules\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Reactive;

/** Presentation only: the owning authorized page supplies already scoped metrics. */
class StatisticsOverview extends StatsOverviewWidget
{
    #[Reactive]
    public array $statistics = [];

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 1;

    protected function getColumns(): int|array|null
    {
        return count($this->statistics) === 1 ? 1 : [
            'default' => 1,
            'md' => 2,
            'xl' => min(4, count($this->statistics)),
        ];
    }

    protected function getStats(): array
    {
        return array_map(function (array $metric): Stat {
            $stat = Stat::make($metric['label'], $metric['value'] ?? '—')
                ->color($metric['color'] ?? 'primary')
                ->icon($metric['icon'] ?? null)
                ->description($metric['description'] ?? null);
            if (isset($metric['progress'])) {
                $stat->description(trim(($metric['description'] ?? '') . ' ' . round((float) $metric['progress'], 1) . '%'));
            }

            return $stat;
        }, $this->statistics);
    }
}
