<?php

declare(strict_types=1);

namespace Modules\Filament\Concerns;

use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Malzariey\FilamentDaterangepickerFilter\Fields\DateRangePicker;
use Modules\Base\Traits\HasDateRangeParser;
use Modules\Filament\Components\Actions\ResetAction;

trait HasDashboardDateFilters
{
    use HasDateRangeParser;
    use HasFiltersForm;

    /**
     * Define a generic date filter plus business-contributed fields.
     */
    public function filtersForm(Schema $schema): Schema
    {
        $dateRange = $this->dashboardDefaultDateRange();
        $fields = $this->dashboardFilterFields();

        return $schema->components([
            Section::make(fn () => $this->getCustomSubheading())
                ->schema([
                    DateRangePicker::make('dateRange')
                        ->label(__('filament-infrastructure::labels.date_range'))
                        ->default($dateRange),
                    ...$fields,
                ])
                ->icon('heroicon-o-calendar-days')
                ->collapsible()
                ->compact()
                ->columns([
                    'default' => 1,
                    'md' => min(2, count($fields) + 1),
                    'xl' => min(3, count($fields) + 1),
                ])
                ->headerActions([
                    ResetAction::make()
                        ->extraParams([
                            'dateRange' => $dateRange,
                            ...$this->dashboardFilterResetState(),
                        ]),
                ]),
        ]);
    }

    /**
     * Describe the validated period plus business-contributed headings.
     */
    public function getCustomSubheading(): ?string
    {
        [$start, $end] = $this->parseDateRange($this->filters['dateRange'] ?? $this->dashboardDefaultDateRange());

        return implode(' | ', [
            __('filament-infrastructure::dashboard.date_range', [
                'start_date' => $start->toFormattedDateString(),
                'end_date' => $end->toFormattedDateString(),
            ]),
            ...$this->dashboardFilterSubheadings(),
        ]);
    }

    protected function dashboardDefaultDateRange(): string
    {
        return now()->format('d/m/Y') . ' - ' . now()->format('d/m/Y');
    }

    protected function dashboardFilterFields(): array
    {
        return [];
    }

    protected function dashboardFilterResetState(): array
    {
        return [];
    }

    protected function dashboardFilterSubheadings(): array
    {
        return [];
    }
}
