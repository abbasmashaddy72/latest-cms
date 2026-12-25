<?php

declare(strict_types=1);

namespace Modules\Filament\Actions\Tables;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Modules\Filament\Models\SavedTableFilter;
use Modules\Filament\Tables\FilterState;
use Modules\Filament\Tables\PreferenceIdentity;

class SaveCurrentFiltersAction extends Action
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->label(__('filament-infrastructure::actions.save_current_filters'))
            ->icon('ri-save-2-line')
            ->color('primary')
            ->outlined()
            ->schema([
                TextInput::make('filter_name')
                    ->maxLength(255)
                    ->label(__('filament-infrastructure::labels.filter_name'))
                    ->required(),
                Toggle::make('is_shared')->label(__('filament-infrastructure::labels.is_shared')),
            ])
            ->action(function (array $data) {
                $livewire = $this->getTable()->getLivewire();
                $currentFilters = $livewire->tableFilters ?? [];
                $filtered = FilterState::nonEmpty($currentFilters);
                SavedTableFilter::create([
                    'user_id' => Filament::auth()->id(),
                    'table_name' => $livewire::class,
                    'panel' => PreferenceIdentity::panel(),
                    'name' => $data['filter_name'],
                    'filters' => $filtered,
                    'is_shared' => (bool) ($data['is_shared'] ?? false),
                ]);
            })
            ->visible(fn () => $this->getTable()->getActiveFiltersCount() > 0);
    }

    public static function getDefaultName(): ?string
    {
        return 'save_current_filters_modal';
    }
}
