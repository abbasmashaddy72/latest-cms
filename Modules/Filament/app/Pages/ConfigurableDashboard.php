<?php

declare(strict_types=1);

namespace Modules\Filament\Pages;

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Modules\Filament\Concerns\HasWidgetCatalogue;

class ConfigurableDashboard extends Dashboard
{
    use HasWidgetCatalogue;

    // Dashboard owns the first position in the Insure360 panel.
    protected static ?int $navigationSort = -1;

    public static function getNavigationSort(): ?int
    {
        return Filament::getCurrentOrDefaultPanel()?->getId() === 'insure360' ? 0 : -1;
    }

    public function getWidgets(): array
    {
        return $this->configuredDashboardWidgets();
    }
}
