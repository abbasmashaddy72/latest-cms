<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature\Exhaustive;

use Filament\Tables\Contracts\HasTable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FilamentRuntimeTestCase;

abstract class RegisteredResourceRuntimeBaseTestCase extends FilamentRuntimeTestCase
{
    abstract public static function resources(): iterable;

    #[DataProvider('resources')]
    public function test_resource_index_executes_table_query_search_sort_filters_and_pagination(string $panel, string $resource): void
    {
        $this->enterRegisteredResource($panel, $resource);

        if (! $resource::canAccess()) {
            $this->get($resource::getUrl('index', panel: $panel))->assertForbidden();

            return;
        }

        $component = Livewire::test($resource::getPages()['index']->getPage())->assertSuccessful();
        $instance = $component->instance();

        // Attendance uses a calendar Page rather than Filament's HasTable.
        // It must render, but table-only assertions must not call undefined methods.
        if (! $instance instanceof HasTable) {
            self::assertFalse(method_exists($instance, 'getTableRecords'));

            return;
        }

        $component->loadTable()->assertSuccessful();
        $records = $component->instance()->getTableRecords();
        $records = $records instanceof Paginator ? $records->getCollection() : $records;
        $component->assertCanSeeTableRecords($records);

        if ($instance->getTable()->isSearchable()) {
            $component->searchTable('__insure360_no_such_record__')->assertCountTableRecords(0)->searchTable('');
        }

        foreach ($instance->getTable()->getColumns() as $column) {
            if ($column->isSortable()) {
                $component->sortTable($column->getName(), 'asc')
                    ->assertSuccessful()
                    ->sortTable($column->getName(), 'desc')
                    ->assertSuccessful();
            }
        }

        foreach ($instance->getTable()->getFilters() as $name => $filter) {
            $component->assertTableFilterExists($name);
        }

        $component->call('gotoPage', 2)
            ->assertSuccessful()
            ->call('gotoPage', 1)
            ->assertSuccessful();
        self::assertNotEmpty($instance->getTable()->getColumns());
    }

    #[DataProvider('resources')]
    public function test_resource_authentication_and_create_form_hydration(string $panel, string $resource): void
    {
        $this->enterRegisteredResource($panel, $resource);

        if (isset($resource::getPages()['create']) && $resource::canCreate()) {
            Livewire::test($resource::getPages()['create']->getPage())->assertSuccessful()->assertFormExists();
        }

        $this->logOutPanel();
        self::assertFalse($resource::canViewAny());
        self::assertFalse($resource::canCreate());
        $this->get($resource::getUrl('index', panel: $panel))->assertRedirect();
    }

    #[DataProvider('resources')]
    public function test_nonexistent_record_urls_fail_safely(string $panel, string $resource): void
    {
        $this->enterRegisteredResource($panel, $resource);
        $tested = 0;

        foreach (['view', 'edit'] as $page) {
            if (! isset($resource::getPages()[$page])) {
                continue;
            }

            $response = $this->get($resource::getUrl($page, ['record' => (string) Str::uuid()], panel: $panel));
            self::assertContains($response->status(), [403, 404], $resource . ':' . $page . ' must deny access or report a missing record.');
            $tested++;
        }

        if ($tested === 0) {
            self::assertArrayNotHasKey('view', $resource::getPages());
            self::assertArrayNotHasKey('edit', $resource::getPages());
        }
    }

    private function enterRegisteredResource(string $panel, string $resource): void
    {
        $registered = $this->enterPanel($panel)->getResources();

        if (! in_array($resource, $registered, true)) {
            self::markTestSkipped($resource . ' is declared in permission metadata but not registered on panel ' . $panel . '; no resource execution coverage claimed.');
        }

        self::assertContains($resource, $registered);
    }
}
