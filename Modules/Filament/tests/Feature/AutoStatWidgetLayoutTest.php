<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire as LivewireSchemaComponent;
use Illuminate\Support\Facades\Config;
use Modules\Developer\Filament\Central\Widgets\EngineeringOverview;
use Modules\Filament\Central\Pages\Dashboard;
use Modules\Filament\Pages\ConfigurableDashboard;
use Modules\Payment\Filament\Central\Widgets\PaymentHealth;
use Modules\Security\Filament\Widgets\CriticalIncidents;
use Modules\Security\Filament\Widgets\ImpersonationActivity;
use Modules\Security\Filament\Widgets\SecurityTrends;
use Modules\Support\Filament\Widgets\SupportTicketStats;
use Tests\Support\FilamentRuntimeTestCase;

class AutoStatWidgetLayoutTest extends FilamentRuntimeTestCase
{
    public function test_central_dashboard_arranges_single_stat_widgets_side_by_side_and_keeps_other_dashboards_unchanged(): void
    {
        $this->enterPanel('central');

        self::assertTrue(Dashboard::usesAutoStatWidgetLayout());
        self::assertFalse(ConfigurableDashboard::usesAutoStatWidgetLayout());

        $dashboard = new Dashboard;
        $components = $dashboard->getWidgetsSchemaComponents([
            EngineeringOverview::class,
            PaymentHealth::class,
            SecurityTrends::class,
            CriticalIncidents::class,
            ImpersonationActivity::class,
            SupportTicketStats::class,
        ]);

        self::assertCount(4, $components);
        self::assertInstanceOf(LivewireSchemaComponent::class, $components[0]);
        self::assertInstanceOf(LivewireSchemaComponent::class, $components[1]);
        self::assertInstanceOf(Grid::class, $components[2]);
        self::assertInstanceOf(LivewireSchemaComponent::class, $components[3]);

        $columns = $components[2]->getColumns();
        self::assertSame([
            'default' => 1,
            'md' => 2,
            'xl' => 3,
        ], $columns);

        $packedChildren = $components[2]->getDefaultChildComponents();
        self::assertCount(3, $packedChildren);
        self::assertSame(
            [SecurityTrends::class, CriticalIncidents::class, ImpersonationActivity::class],
            array_map(fn (LivewireSchemaComponent $child): string => $child->getComponent(), $packedChildren),
        );
        self::assertSame([
            'default' => 1,
            'md' => 1,
            'xl' => 1,
        ], $packedChildren[0]->getColumnSpan());
        self::assertSame([
            'default' => 1,
            'md' => 1,
            'xl' => 1,
        ], $packedChildren[1]->getColumnSpan());
        self::assertSame([
            'default' => 1,
            'md' => 'full',
            'xl' => 1,
        ], $packedChildren[2]->getColumnSpan());
    }

    public function test_auto_stat_layout_adapts_for_two_compact_widgets_and_is_configurable(): void
    {
        $this->enterPanel('central');

        $dashboard = new Dashboard;
        $twoComponents = $dashboard->getWidgetsSchemaComponents([
            SecurityTrends::class,
            CriticalIncidents::class,
        ]);

        self::assertCount(1, $twoComponents);
        self::assertInstanceOf(Grid::class, $twoComponents[0]);
        self::assertSame([
            'default' => 1,
            'md' => 2,
            'xl' => 2,
        ], $twoComponents[0]->getColumns());

        Config::set('filament-infrastructure.dashboard.auto_stat_layout.dashboards.' . Dashboard::class, false);
        self::assertFalse(Dashboard::usesAutoStatWidgetLayout());

        $legacyComponents = $dashboard->getWidgetsSchemaComponents([
            SecurityTrends::class,
            CriticalIncidents::class,
            ImpersonationActivity::class,
        ]);

        self::assertCount(3, $legacyComponents);
        self::assertContainsOnlyInstancesOf(LivewireSchemaComponent::class, $legacyComponents);
    }
}
