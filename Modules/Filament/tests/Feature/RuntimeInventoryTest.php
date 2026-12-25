<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Widgets\WidgetConfiguration;
use Illuminate\Support\Facades\File;
use Modules\Base\Modules\ModuleRegistry;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\RuntimeCases;

class RuntimeInventoryTest extends FilamentRuntimeTestCase
{
    #[DataProviderExternal(RuntimeCases::class, 'panels')]
    public function test_export_resolved_registration_without_credentials_or_record_values(string $id): void
    {
        $panel = $this->enterPanel($id);
        $resources = [];

        foreach ($panel->getResources() as $resource) {
            $pages = [];

            foreach ($resource::getPages() as $name => $registration) {
                $pages[$name] = $registration->getPage();
            }

            $relations = [];

            foreach ($resource::getRelations() as $relation) {
                $relations = [...$relations, ...(is_string($relation) ? [$relation] : $relation->getManagers())];
            }

            $resources[$resource] = [
                'pages' => $pages,
                'relation_managers' => $relations,
                'can_access' => $resource::canAccess(),
                'index_url' => $resource::getUrl('index', panel: $id),
            ];
        }

        $widgets = array_map(static fn ($widget): string => $widget instanceof WidgetConfiguration ? $widget->widget : $widget, $panel->getWidgets());
        $report = [
            'generated_at' => now()->toIso8601String(),
            'environment' => app()->environment(),
            'status' => 'runtime_registration_inventory_only',
            'panel' => $id,
            'path' => $panel->getPath(),
            'guard' => $panel->getAuthGuard(),
            'modules' => array_keys(app(ModuleRegistry::class)->all()),
            'resources' => $resources,
            'pages' => $panel->getPages(),
            'widgets' => $widgets,
        ];
        $directory = getenv('INSURE360_TEST_REPORT_DIRECTORY') ?: storage_path('generated/tests');
        File::ensureDirectoryExists($directory);
        File::put($directory . '/runtime-panel-' . $id . '.json', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        self::assertSame('testing', $report['environment']);
        self::assertSame($id, $report['panel']);
    }
}
