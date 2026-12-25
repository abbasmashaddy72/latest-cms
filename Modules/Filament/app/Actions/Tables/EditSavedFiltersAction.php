<?php

declare(strict_types=1);

namespace Modules\Filament\Actions\Tables;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Modules\Filament\Models\SavedTableFilter;
use Modules\Filament\Tables\PreferenceIdentity;

class EditSavedFiltersAction extends Action
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->label(__('filament-infrastructure::actions.edit_saved_filters'))
            ->color('gray')
            ->icon('ri-filter-3-line')
            ->outlined()
            ->schema(function () {
                $tableName = get_class($this->getTable()->getLivewire());
                $filters = SavedTableFilter::query()
                    ->where('user_id', Filament::auth()->id())
                    ->where('panel', PreferenceIdentity::panel())
                    ->where('table_name', $tableName)
                    ->get();

                if ($filters->isEmpty()) {
                    return [
                        TextEntry::make('no_filters')
                            ->label(__('filament-infrastructure::labels.no_filters'))
                            ->state(__('filament-infrastructure::labels.no_saved_filters')),
                    ];
                }

                return $filters->map(function ($filter) {
                    return Section::make($filter->name)
                        ->schema([
                            TextInput::make("name_{$filter->id}")
                                ->label(__('filament-infrastructure::labels.name_filter', ['name' => $filter->name]))
                                ->default($filter->name),
                            Toggle::make("is_shared_{$filter->id}")
                                ->label(__('filament-infrastructure::labels.is_shared_filter'))
                                ->default($filter->is_shared)
                                ->inline(),
                            Toggle::make("delete_{$filter->id}")
                                ->label(__('filament-infrastructure::labels.delete_filter'))
                                ->inline()
                                ->disabled($filter->is_default),
                        ])->collapsible()
                        ->collapsed();
                })
                    ->toArray();
            })
            ->action(function (array $data) {
                $tableName = get_class($this->getTable()->getLivewire());
                $filters = SavedTableFilter::query()
                    ->where('user_id', Filament::auth()->id())
                    ->where('panel', PreferenceIdentity::panel())
                    ->where('table_name', $tableName)
                    ->get();

                foreach ($filters as $filter) {
                    $deleteKey = "delete_{$filter->id}";
                    $nameKey = "name_{$filter->id}";
                    $sharedKey = "is_shared_{$filter->id}";

                    if (! $filter->is_default && (bool) ($data[$deleteKey] ?? null)) {
                        $filter->delete();

                        continue;
                    }
                    $filter->name = $data[$nameKey] ?? $filter->name;
                    $filter->is_shared = (bool) ($data[$sharedKey] ?? false);
                    $filter->save();
                }
            })
            ->visible(function () {
                return SavedTableFilter::query()
                    ->where('user_id', Filament::auth()->id())
                    ->where('panel', PreferenceIdentity::panel())
                    ->where('table_name', get_class($this->getTable()->getLivewire()))
                    ->exists();
            });
    }

    public static function getDefaultName(): ?string
    {
        return 'edit_saved_filters_drawer';
    }
}
