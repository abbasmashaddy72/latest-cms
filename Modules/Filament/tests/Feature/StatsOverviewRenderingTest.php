<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Livewire\Livewire;
use Modules\Filament\Tests\Fixtures\StatsOverviewRenderingWidget;
use Modules\Filament\Widgets\StatisticsOverview;
use Tests\TestCase;

class StatsOverviewRenderingTest extends TestCase
{
    public function test_shared_presenter_renders_native_semantic_colors_and_unavailable_values(): void
    {
        Livewire::test(StatisticsOverview::class, ['statistics' => [
            [
                'label' => 'Available credits',
                'value' => 125,
                'color' => 'success',
                'icon' => 'heroicon-o-credit-card',
                'description' => 'Ready to use',
            ],
            [
                'label' => 'Failed requests',
                'value' => 3,
                'color' => 'danger',
                'icon' => 'heroicon-o-exclamation-triangle',
            ],
            [
                'label' => 'Pending imports',
                'value' => 2,
                'color' => 'warning',
                'description' => 'Awaiting review',
            ],
            [
                'label' => 'Unavailable comparison',
                'value' => null,
                'color' => 'gray',
            ],
        ]])
            ->assertOk()
            ->assertSee('fi-wi-stats-overview-stat', escape: false)
            ->assertSee('fi-color-success', escape: false)
            ->assertSee('fi-color-danger', escape: false)
            ->assertSee('fi-color-warning', escape: false)
            ->assertSee('Ready to use')
            ->assertSee('—');
    }

    /**
     * A basic feature test example.
     */
    public function test_stats_render_with_schema_context_and_preserve_chart_and_link_details(): void
    {
        Livewire::test(StatsOverviewRenderingWidget::class)
            ->assertOk()
            ->assertSee('Disposable widget overview')
            ->assertSee('Verified policies')
            ->assertSee('42')
            ->assertSee('Seven more policies')
            ->assertSee('statsOverviewStatChart', escape: false)
            ->assertSee('href="/widget-test/policies"', escape: false)
            ->assertSee('wire:poll.30s', escape: false);
    }

    public function test_stats_rerender_after_a_livewire_refresh(): void
    {
        Livewire::test(StatsOverviewRenderingWidget::class)
            ->set('total', 43)
            ->call('$refresh')
            ->assertOk()
            ->assertSee('Verified policies')
            ->assertSee('43');
    }
}
