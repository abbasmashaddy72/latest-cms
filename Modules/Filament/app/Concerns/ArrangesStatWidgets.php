<?php

declare(strict_types=1);

namespace Modules\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire as LivewireComponent;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\WidgetConfiguration;

trait ArrangesStatWidgets
{
    public static function usesAutoStatWidgetLayout(): bool
    {
        $layout = config('filament-infrastructure.dashboard.auto_stat_layout');

        return ($layout['enabled'] ?? false) && ($layout['dashboards'][static::class] ?? false);
    }

    /**
     * @param array<string | WidgetConfiguration> $widgets
     * @param array<string, mixed> $data
     * @return array<Component | Action | ActionGroup>
     */
    #[Unexposed]
    public function getWidgetsSchemaComponents(array $widgets, array $data = []): array
    {
        $components = parent::getWidgetsSchemaComponents($widgets, $data);

        if (! static::usesAutoStatWidgetLayout()) {
            return $components;
        }

        $layout = config('filament-infrastructure.dashboard.auto_stat_layout');
        $maxColumns = max(2, min(4, (int) ($layout['max_columns'] ?? 3)));
        $arranged = [];
        $row = [];
        $units = 0;

        foreach ($components as $component) {
            $widget = $component instanceof LivewireComponent ? $component->getComponent() : null;
            $size = is_string($widget) && is_subclass_of($widget, StatsOverviewWidget::class) ? (int) ($layout['compact_widgets'][$widget] ?? 0) : 0;
            $compact = in_array($size, [1, 2], true) && $size < $maxColumns;

            if ($row !== [] && (! $compact || $units + $size > $maxColumns)) {
                $arranged[] = $this->compactStatRow($row, $units);
                $row = [];
                $units = 0;
            }

            if ($compact) {
                $row[] = [$component, $size];
                $units += $size;
            } else {
                $arranged[] = $component;
            }
        }

        if ($row !== []) {
            $arranged[] = $this->compactStatRow($row, $units);
        }

        return $arranged;
    }

    /** @param non-empty-list<array{LivewireComponent, int}> $row */
    private function compactStatRow(array $row, int $units): Grid
    {
        $count = count($row);
        $children = [];
        $mediumUnits = 0;

        foreach ($row as $index => [$child, $size]) {
            // A two-card widget spans a whole medium row. Fill the remaining
            // row when the next widget cannot share it.
            $nextSize = $row[$index + 1][1] ?? 2;
            $mediumSpan = $size === 2 || ($mediumUnits === 0 && $nextSize === 2) ? 2 : 1;
            $mediumUnits = ($mediumUnits + $mediumSpan) % 2;

            $children[] = $child
                ->liberatedFromContainerGrid(false)
                ->columnSpan([
                    'default' => 1,
                    'md' => $mediumSpan === 2 ? 'full' : 1,
                    'xl' => $count === 1 ? 'full' : $size,
                ])
                ->extraAttributes(['class' => 'fi-auto-stat-item', 'data-stat-count' => (string) $size]);
        }

        return Grid::make([
            'default' => 1,
            'md' => $count === 1 ? 1 : 2,
            'xl' => $count === 1 ? 1 : $units,
        ])->columnSpanFull()->extraAttributes(['class' => 'fi-auto-stat-grid'])->schema($children);
    }
}
