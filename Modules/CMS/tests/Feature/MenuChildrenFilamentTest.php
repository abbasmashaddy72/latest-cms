<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\CMS\Filament\Resources\MenuResource\Pages\EditMenu;
use Modules\CMS\Filament\Resources\MenuResource\RelationManagers\ChildrenRelationManager;
use Modules\CMS\Models\Menu;
use Tests\Support\FilamentRuntimeTestCase;

class MenuChildrenFilamentTest extends FilamentRuntimeTestCase
{
    public function test_child_create_edit_delete_and_restore_preserve_the_parent_and_inherited_menu_type(): void
    {
        $this->enterPanel('cms');
        $parent = Menu::create([
            'name' => 'Runtime Parent',
            'type' => 'header',
            'is_active' => true,
            'is_external' => false,
            'order' => 0,
        ]);
        $parameters = ['ownerRecord' => $parent, 'pageClass' => EditMenu::class];
        Livewire::test(ChildrenRelationManager::class, $parameters)->callAction(TestAction::make('create')
            ->table(), data: [
                'name' => 'Runtime Child',
                'url' => '/runtime-child',
                'is_active' => true,
                'is_external' => false,
                'order' => 1,
            ])->assertHasNoFormErrors();
        $child = $parent->children()->sole();
        self::assertSame($parent->id, $child->parent_id);
        self::assertSame($parent->type, $child->type);
        Livewire::test(ChildrenRelationManager::class, $parameters)->callAction(TestAction::make('edit')
            ->table($child), data: ['name' => 'Updated Child', 'order' => 2])->assertHasNoFormErrors();
        self::assertSame('Updated Child', $child->fresh()->name);
        self::assertSame(2, $child->fresh()->order);
        Livewire::test(ChildrenRelationManager::class, $parameters)->callAction(TestAction::make('delete')
            ->table($child))->assertHasNoFormErrors();
        $this->assertSoftDeleted($child);
        Livewire::test(ChildrenRelationManager::class, $parameters)->filterTable('trashed', false)->callAction(TestAction::make('restore')
            ->table($child->fresh()))->assertHasNoFormErrors();
        self::assertNull($child->fresh()->deleted_at);
        self::assertNotNull($parent->fresh());
    }
}
