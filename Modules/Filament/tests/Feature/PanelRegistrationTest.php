<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelRegistry;
use Filament\Widgets\Widget;
use Modules\AI\Filament\Central\Pages\AiDashboard;
use Modules\AI\Filament\Central\Widgets\MonitorStats;
use Modules\AI\Filament\Central\Widgets\UsageChart;
use Modules\API\Filament\Central\Resources\Credentials\CredentialResource;
use Modules\API\Filament\Central\Widgets\ApiOverviewStats;
use Modules\API\Filament\Central\Widgets\GenerationStats;
use Modules\API\Filament\Central\Widgets\ModuleCoverageStats;
use Modules\Comms\Filament\Resources\EventResource;
use Modules\Comms\Filament\Resources\MailResource;
use Modules\Comms\Filament\Resources\SuppressionResource;
use Modules\Filament\Pages\Theme;
use Modules\Filament\Plugins\FilamentPlugin;
use Modules\Filament\Support\PanelIds;
use Modules\Tenant\Plugins\TenantPlugin;
use ReflectionClass;
use Rmsramos\Activitylog\Resources\Activitylog\ActivitylogResource;
use Tests\TestCase;

class PanelRegistrationTest extends TestCase
{
    public function test_central_management_uses_central_discovery_without_leaking_to_other_panels(): void
    {
        $central = Filament::getPanel('central');
        $centralWidgets = [
            MonitorStats::class,
            UsageChart::class,
            ApiOverviewStats::class,
            GenerationStats::class,
            ModuleCoverageStats::class,
        ];

        foreach ($centralWidgets as $widget) {
            self::assertTrue($widget::isDiscovered(), $widget);
            self::assertSame(1, count(array_filter($central->getWidgets(), static fn (string $registered): bool => $registered === $widget)), $widget);
        }

        foreach (Filament::getPanels() as $panel) {
            if ($panel->getId() === 'central') {
                continue;
            }
            foreach (['getResources', 'getPages', 'getWidgets'] as $method) {
                foreach ($panel->{$method}() as $class) {
                    self::assertStringNotContainsString('\\Filament\\Central\\', $class, $panel->getId());
                }
            }
        }
        self::assertContains(AiDashboard::class, $central->getPages());
        self::assertContains(CredentialResource::class, $central->getResources());
    }

    public function test_panel_identifiers_include_new_registrations_only_for_the_matching_guard(): void
    {
        app(PanelRegistry::class)->register(Panel::make()
            ->id('additional-central')
            ->authGuard('web'));
        app(PanelRegistry::class)->register(Panel::make()
            ->id('additional-tenant')
            ->authGuard('tenant'));
        self::assertContains('additional-central', PanelIds::forGuard('web'));
        self::assertNotContains('additional-tenant', PanelIds::forGuard('web'));
        self::assertContains('additional-tenant', PanelIds::forGuard('tenant'));
        self::assertNotContains(PanelIds::CENTRAL, PanelIds::forGuard('tenant'));
        self::assertNotContains('customer', PanelIds::forGuard('tenant'));
        self::assertNotContains('sub_agent', PanelIds::forGuard('tenant'));
    }

    public function test_plugins_preserve_every_existing_panel_resource_page_and_widget(): void
    {
        $expected = json_decode(file_get_contents(module_path('Filament', 'tests/Fixtures/panel-registration-baseline.json')), true, flags: JSON_THROW_ON_ERROR);
        $panels = Filament::getPanels();
        self::assertSame(array_keys($expected), array_keys($panels));

        foreach ($panels as $id => $panel) {
            self::assertNotEmpty($panel->getPlugins(), "{$id}: owner plugins must be registered");

            foreach (['resources', 'pages', 'widgets'] as $kind) {
                $classes = array_values(array_unique($panel->{'get' . ucfirst($kind)}()));

                if ($kind === 'resources') {
                    // Owned guards retain the package's forms, pages, widgets and route slugs.
                    foreach ([
                        MailResource::class => \Backstage\Mails\Resources\MailResource::class,
                        SuppressionResource::class => \Backstage\Mails\Resources\SuppressionResource::class,
                        EventResource::class => \Backstage\Mails\Resources\EventResource::class,
                    ] as $owned => $original) {
                        if (($index = array_search($owned, $classes, true)) !== false) {
                            self::assertTrue((new ReflectionClass($owned))->isSubclassOf($original));
                            self::assertSame($original::getSlug(), $owned::getSlug());
                            $classes[$index] = $original;
                        }
                    }
                }
                $normalize = static function (string $class): string {
                    $legacyResources = [
                        'Vormkracht10\\FilamentMails\\Resources\\EventResource' => \Backstage\Mails\Resources\EventResource::class,
                        'Vormkracht10\\FilamentMails\\Resources\\MailResource' => \Backstage\Mails\Resources\MailResource::class,
                        'Vormkracht10\\FilamentMails\\Resources\\SuppressionResource' => \Backstage\Mails\Resources\SuppressionResource::class,
                        'Rmsramos\\Activitylog\\Resources\\ActivitylogResource' => ActivitylogResource::class,
                    ];
                    $class = $legacyResources[$class] ?? $class;

                    return class_exists($class) ? (new ReflectionClass($class))->getName() : $class;
                };
                $classes = array_values(array_unique(array_map($normalize, $classes)));
                $baseline = array_values(array_unique(array_map($normalize, $expected[$id][$kind])));

                if ($kind === 'widgets') {
                    $declared = [];

                    foreach (glob(base_path('Modules/*/module.json')) as $manifestPath) {
                        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);

                        foreach ($manifest['surfaces']['widgets'] as $surface) {
                            if (is_string($surface['class'] ?? null) && in_array($id, $surface['panels'], true)) {
                                self::assertTrue(is_subclass_of($surface['class'], Widget::class));
                                $declared[] = $normalize($surface['class']);
                            }
                        }
                    }

                    self::assertSame([], array_values(array_diff($classes, $baseline)), "{$id}: unexpected registered widgets");
                    self::assertSame([], array_values(array_diff($baseline, [...$classes, ...$declared])), "{$id}: missing registered or catalogue widget declarations");

                    continue;
                }

                sort($classes);
                sort($baseline);
                self::assertSame($baseline, $classes, "{$id}: {$kind}");
            }
        }
    }

    public function test_central_infrastructure_is_registered_only_on_the_central_panel(): void
    {
        $central = Filament::getPanel('central');
        self::assertTrue($central->hasPlugin(TenantPlugin::make()->getId()));
        self::assertTrue($central->hasPlugin(FilamentPlugin::make()->getId()));
        $customer = Panel::make()->id('customer');
        TenantPlugin::make()->register($customer);
        FilamentPlugin::make()->register($customer);
        self::assertSame([], $customer->getResources());
        self::assertSame([Theme::class], $customer->getPages());
    }
}
