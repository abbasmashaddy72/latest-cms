<?php

declare(strict_types=1);

namespace Modules\Filament\Panel;

use BezhanSalleh\PanelSwitch\PanelSwitch;
use Closure;
use Filament\Facades\Filament;

class PanelSwitching
{
    public function configure(Closure $eligiblePanels, array $icons, array $labels): void
    {
        PanelSwitch::configureUsing(function (PanelSwitch $switch) use ($eligiblePanels, $icons, $labels): void {
            $actor = Filament::auth()->user();
            $panels = array_values(array_filter($eligiblePanels(), function (string $id) use ($actor): bool {
                $panel = Filament::getPanels()[$id] ?? null;

                return $panel !== null && $actor !== null && $actor->canAccessPanel($panel);
            }));
            $switch->modalHeading(__('filament-infrastructure::actions.panel_switch_modal.heading'))->modalWidth('md')->slideOver()->iconSize(16)->icons($icons)->labels($labels)->panels($panels)->isVisible(fn (): bool => ! preg_match('/mobile|android|iphone|ipad|tablet/i', (string) request()->userAgent()) && count($panels) > 1);
        });
    }
}
