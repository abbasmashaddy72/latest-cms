<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Unit;

use Modules\CMS\Filament\Resources\MenuResource;
use Modules\CMS\Filament\Widgets\PublishingHealth;
use Modules\Developer\Filament\Central\Pages\HorizonMonitor;
use Modules\Developer\Filament\Central\Pages\PulseMonitor;
use Modules\Developer\Filament\Central\Pages\ScheduleMonitor;
use Modules\InCore\Filament\Abstracts\Resources\BasePolicyResource;
use Modules\InCore\Filament\Pages\Dashboard;
use Modules\InCore\Filament\Widgets\LineOfBusiness\StatPoliciesWidget;
use Modules\InCore\Filament\Widgets\Records\TableTargetOverview;
use Modules\Payment\Filament\Central\Pages\PaymentAdministration;
use PHPUnit\Framework\TestCase;
use Tests\Support\RuntimeCases;

class RuntimeCaseDiscoveryTest extends TestCase
{
    public function test_registry_false_does_not_remove_plugin_registered_resources_and_pages(): void
    {
        $resources = array_column(iterator_to_array(RuntimeCases::surfaces('resources')), 1);
        $pages = array_column(iterator_to_array(RuntimeCases::surfaces('pages')), 1);
        self::assertContains(MenuResource::class, $resources);
        self::assertContains(PaymentAdministration::class, $pages);
        self::assertNotContains(BasePolicyResource::class, $resources);
        self::assertContains(Dashboard::class, $pages);
    }

    public function test_widgets_include_plugin_and_record_bound_components_without_catalogue_metadata(): void
    {
        $widgets = array_column(iterator_to_array(RuntimeCases::surfaces('widgets')), 1);
        self::assertContains(StatPoliciesWidget::class, $widgets);
        self::assertContains(PublishingHealth::class, $widgets);
        self::assertContains(TableTargetOverview::class, $widgets);
    }

    public function test_module_selection_preserves_every_concrete_declared_filament_surface(): void
    {
        foreach (glob(dirname(__DIR__, 4) . '/Modules/*/module.json') as $path) {
            $manifest = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

            foreach (['resources', 'pages', 'widgets'] as $kind) {
                $actual = iterator_to_array(RuntimeCases::surfaces($kind, $manifest['name']));

                foreach ($manifest['surfaces'][$kind] ?? [] as $surface) {
                    if (empty($surface['class']) || ! RuntimeCases::isConcreteClass($surface['class'])) {
                        continue;
                    }

                    $panels = array_intersect($surface['panels'] ?? [], array_column(iterator_to_array(RuntimeCases::panels()), 0));

                    foreach ($panels as $panel) {
                        $case = $manifest['name'] . ':' . $panel . ':' . $surface['key'];
                        self::assertSame([$panel, $surface['class']], array_slice($actual[$case] ?? [], 0, 2), $case);
                    }
                }
            }
        }
    }

    public function test_monitor_pages_use_existing_developer_owned_classes_and_central_scope(): void
    {
        $developer = iterator_to_array(RuntimeCases::surfaces('pages', 'Developer'));
        $filament = array_column(iterator_to_array(RuntimeCases::surfaces('pages', 'Filament')), 1);

        foreach ([HorizonMonitor::class, PulseMonitor::class, ScheduleMonitor::class] as $page) {
            self::assertContains(['central', $page], array_values($developer));
            self::assertNotContains($page, $filament);
        }
    }
}
