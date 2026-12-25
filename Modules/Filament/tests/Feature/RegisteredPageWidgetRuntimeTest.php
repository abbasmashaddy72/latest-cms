<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Livewire\Component;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Support\RuntimeCases;
use Tests\TestCase;

/**
 * Fast registration contracts for the actual panel catalogue, including
 * plugin/vendor entries absent from module.json. No Livewire mounts, tenant
 * creation, database queries, or record-specific assumptions belong here.
 *
 * Deep runtime rendering/CRUD coverage remains in module feature tests and
 * Modules/Filament/tests/Feature/Exhaustive (included in the slow scope).
 */
class RegisteredPageWidgetRuntimeTest extends TestCase
{
    #[DataProviderExternal(RuntimeCases::class, 'panels')]
    public function test_registered_widgets_are_concrete_livewire_widget_classes(string $id): void
    {
        $panel = Filament::getPanel($id);

        foreach ($panel->getWidgets() as $widget) {
            $class = $widget instanceof WidgetConfiguration ? $widget->widget : $widget;

            self::assertIsString($class, "{$id}: widget registration must resolve to a class");
            self::assertTrue(is_subclass_of($class, Widget::class), "{$id}: {$class} must extend Filament Widget");
        }

        self::assertSame($id, $panel->getId());
    }

    #[DataProviderExternal(RuntimeCases::class, 'panels')]
    public function test_registered_resources_and_pages_have_valid_livewire_page_classes(string $id): void
    {
        $panel = Filament::getPanel($id);

        foreach ($panel->getResources() as $resource) {
            self::assertTrue(is_subclass_of($resource, Resource::class), "{$id}: {$resource} must extend Filament Resource");
            $pages = $resource::getPages();
            self::assertArrayHasKey('index', $pages, "{$id}: {$resource} must register an index page");

            foreach ($pages as $name => $registration) {
                $page = $registration->getPage();
                self::assertTrue(is_subclass_of($page, Component::class), "{$id}: {$resource}/{$name} must be a Livewire page");
            }
        }

        foreach ($panel->getPages() as $page) {
            self::assertTrue(is_subclass_of($page, Component::class), "{$id}: {$page} must extend Livewire Component");
            self::assertNotSame('', trim((string) $page::getSlug()), "{$id}: {$page} requires a route slug");
        }

        self::assertSame($id, $panel->getId());
    }
}
