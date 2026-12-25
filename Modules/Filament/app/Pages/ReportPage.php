<?php

declare(strict_types=1);

namespace Modules\Filament\Pages;

use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Malzariey\FilamentDaterangepickerFilter\Fields\DateRangePicker;
use Modules\Base\Traits\HasDateRangeParser;
use Modules\Filament\Concerns\HasNavigationTitle;

abstract class ReportPage extends Page
{
    use HasDateRangeParser;
    use HasFiltersForm;
    use HasNavigationTitle;
    use HasPageShield;

    protected static string $titleKey = 'filament-infrastructure::labels.reports.title';

    protected static ?int $navigationSort = 100;

    public static function getNavigationSort(): ?int
    {
        return static::$navigationSort;
    }

    /**
     * Default group name for sidebar.
     */
    public static function getNavigationGroup(): string
    {
        return __('filament-infrastructure::navigations.reports.group');
    }

    /**
     * Use same label as title by default.
     */
    public static function getNavigationLabel(): string
    {
        return __(static::$titleKey);
    }

    /**
     * Provide a default title if child class doesn't override.
     */

    /**
     * Final filters form method — always shows date first, merges others.
     */
    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema(array_merge($this->getDefaultFilterFormSchema(), $this->getCustomFilterFormSchema()))
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    '2xl' => 4,
                ]),
        ]);
    }

    public function persistsFiltersInSession(): bool
    {
        return false;
    }

    protected function reportDateRange(): array
    {
        return $this->parseDateRange($this->filters['dateRange'] ?? [today()->toDateString(), today()->toDateString()]);
    }

    /**
     * Always-present date filter.
     */
    protected function getDefaultFilterFormSchema(): array
    {
        return [
            DateRangePicker::make('dateRange')
                ->label(__('filament-infrastructure::labels.reports.date_range'))
                ->defaultToday(),
        ];
    }

    /**
     * Optional filters defined in child class (if exists).
     */
    protected function getCustomFilterFormSchema(): array
    {
        if (method_exists($this, 'getFilterFormSchema')) {
            return $this->getFilterFormSchema();
        }

        return [];
    }
}
