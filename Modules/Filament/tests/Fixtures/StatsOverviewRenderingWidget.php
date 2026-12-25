<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Fixtures;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverviewRenderingWidget extends StatsOverviewWidget
{
    public int $total = 42;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Disposable widget overview';

    protected ?string $pollingInterval = '30s';

    /** @return array<Stat> */
    protected function getStats(): array
    {
        return [
            Stat::make('Verified policies', $this->total)
                ->description('Seven more policies')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->icon('heroicon-o-document-text')
                ->chart([1, 3, 2, 7])
                ->color('success')
                ->url('/widget-test/policies'),
        ];
    }
}
