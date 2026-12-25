<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Base\Models\Concerns\PreservesBusinessHistory;
use Modules\Base\Models\Concerns\RetainsBusinessRecord;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\CrudCases;
use Tests\Support\FilamentRuntimeTestCase;

#[Group('slow')]
class ResourceCrudRuntimeTest extends FilamentRuntimeTestCase
{
    #[DataProviderExternal(CrudCases::class, 'resources')]
    public function test_create_read_edit_and_view_persist_the_submitted_values(string $panel, string $resource, array $data, string $unique): void
    {
        $this->enterPanel($panel);
        $record = $this->createRecord($resource, $data);
        self::assertSame($data['name'], $record->name);
        self::assertSame($record->name, $resource::getRecordTitle($record));
        $this->table($resource)->searchTable($record->name)->assertCanSeeTableRecords([$record]);
        $pages = $resource::getPages();

        if (isset($pages['view'])) {
            Livewire::test($pages['view']->getPage(), ['record' => $record->getRouteKey()])->assertSuccessful()->assertSee($record->name);
        }

        if (isset($pages['edit'])) {
            Livewire::test($pages['edit']->getPage(), ['record' => $record->getRouteKey()])->assertSchemaStateSet(['name' => $data['name']])->fillForm(['name' => 'Runtime Updated'])->call('save')->assertHasNoFormErrors()->assertNotified();
        } else {
            $this->table($resource)
                ->callAction(TestAction::make('edit')
                    ->table($record), data: ['name' => 'Runtime Updated'])
                ->assertHasNoFormErrors()
                ->assertNotified();
        }

        self::assertSame('Runtime Updated', $record->fresh()->name);
        $this->table($resource)->searchTable('Runtime Updated')->assertCanSeeTableRecords([$record->fresh()]);
    }

    #[DataProviderExternal(CrudCases::class, 'resources')]
    public function test_empty_required_input_is_rejected_without_persistence(string $panel, string $resource, array $data, string $unique): void
    {
        $this->enterPanel($panel);
        $model = $resource::getModel();
        $before = $model::query()->count();
        $data['name'] = '';
        $pages = $resource::getPages();

        if (isset($pages['create'])) {
            Livewire::test($pages['create']->getPage())->fillForm($data)->call('create')->assertHasFormErrors(['name' => 'required']);
        } else {
            $this->table($resource)->callAction('create', data: $data)->assertHasFormErrors(['name' => 'required']);
        }

        self::assertSame($before, $model::query()->count());
    }

    #[DataProviderExternal(CrudCases::class, 'resources')]
    public function test_delete_restore_force_delete_and_bulk_delete_affect_only_disposable_records(string $panel, string $resource, array $data, string $unique): void
    {
        $this->enterPanel($panel);
        $record = $this->createRecord($resource, $data);

        if (in_array(RetainsBusinessRecord::class, class_uses_recursive($record), true)) {
            // Retained geography/reference records are editable but cannot be
            // deleted, even by an administrator using a generic CRUD surface.
            self::assertFalse($resource::canDelete($record));
            $this->table($resource)->assertActionHidden(TestAction::make('delete')->table($record));
            self::assertNotNull($record->fresh());

            return;
        }

        $softDeletes = in_array(SoftDeletes::class, class_uses_recursive($record), true);
        $this->table($resource)
            ->callAction(TestAction::make('delete')
                ->table($record))
            ->assertHasNoFormErrors();

        if ($softDeletes) {
            $this->assertSoftDeleted($record);
            $this->table($resource)
                ->filterTable('trashed', false)
                ->callAction(TestAction::make('restore')
                    ->table($record->fresh()))
                ->assertHasNoFormErrors();
            self::assertNull($record->fresh()->deleted_at);
            $record->refresh();
            $this->table($resource)
                ->selectTableRecords([$record->getKey()])
                ->callAction(TestAction::make('delete')
                    ->table()
                    ->bulk())
                ->assertHasNoFormErrors();
            $this->assertSoftDeleted($record);
            $this->table($resource)
                ->filterTable('trashed', false)
                ->selectTableRecords([$record->getKey()])
                ->callAction(TestAction::make('restore')
                    ->table()
                    ->bulk())
                ->assertHasNoFormErrors();
            self::assertNull($record->fresh()->deleted_at);
            $record->refresh();
            $this->table($resource)
                ->callAction(TestAction::make('delete')
                    ->table($record))
                ->assertHasNoFormErrors();

            if (in_array(PreservesBusinessHistory::class, class_uses_recursive($record), true)) {
                self::assertFalse($resource::canForceDelete($record));
                $this->assertSoftDeleted($record);
            } else {
                $this->table($resource)
                    ->filterTable('trashed', false)
                    ->callAction(TestAction::make('forceDelete')
                        ->table($record->fresh()))
                    ->assertHasNoFormErrors();
                $this->assertModelMissing($record);
            }
        } else {
            $this->assertModelMissing($record);
        }
        $data['name'] = 'Runtime Bulk';
        $data[$unique] = $unique === 'name' ? $data['name'] : 'RUNTIME-BULK';
        $bulk = $this->createRecord($resource, $data);
        $bulkPage = $this->table($resource)
            ->assertActionVisible(TestAction::make('delete')
                ->table()
                ->bulk())
            ->selectTableRecords([$bulk->getKey()])
            ->mountAction(TestAction::make('delete')
                ->table()
                ->bulk())
            ->assertSuccessful()
            ->callMountedAction();
        $bulkPage->assertSuccessful()->assertHasNoFormErrors();

        if ($softDeletes) {
            $this->assertSoftDeleted($bulk);

            if (in_array(PreservesBusinessHistory::class, class_uses_recursive($bulk), true)) {
                self::assertFalse($resource::canForceDeleteAny());
                $this->assertSoftDeleted($bulk);
            } else {
                $this->table($resource)
                    ->filterTable('trashed', false)
                    ->selectTableRecords([$bulk->getKey()])
                    ->callAction(TestAction::make('forceDelete')
                        ->table()
                        ->bulk())
                    ->assertHasNoFormErrors();
                $this->assertModelMissing($bulk);
            }
        } else {
            $this->assertModelMissing($bulk);
        }
    }

    private function createRecord(string $resource, array $data): Model
    {
        self::assertTrue($resource::canCreate());
        $pages = $resource::getPages();

        if (isset($pages['create'])) {
            Livewire::test($pages['create']->getPage())->fillForm($data)->call('create')->assertHasNoFormErrors()->assertNotified();
        } else {
            Livewire::test($pages['index']->getPage())->callAction('create', data: $data)->assertHasNoFormErrors()->assertNotified();
        }

        $model = $resource::getModel();
        $instance = new $model;
        $column = method_exists($instance, 'isTranslatableAttribute') && $instance->isTranslatableAttribute('name')
            ? 'name->' . app()->getLocale()
            : 'name';

        return $model::query()->where($column, $data['name'])->sole();
    }

    private function table(string $resource): Testable
    {
        return Livewire::test($resource::getPages()['index']->getPage())->resetTableFilters();
    }
}
