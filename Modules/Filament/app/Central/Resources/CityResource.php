<?php

declare(strict_types=1);

namespace Modules\Filament\Central\Resources;

use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Malzariey\FilamentDaterangepickerFilter\Fields\DateRangePicker;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\Base\Models\City;
use Modules\Base\Models\Country;
use Modules\Base\Models\State;
use Modules\Filament\Central\Resources\CityResource\Pages\ManageCities;
use Modules\Filament\Resources\AuthorizedResource;

class CityResource extends AuthorizedResource
{
    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $model = City::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-building-line';

    protected static ?int $navigationSort = 16;

    public static function getNavigationLabel(): string
    {
        return __('navigations.labels.cities');
    }

    public static function getModelLabel(): string
    {
        return __('navigations.singular.city');
    }

    public static function getNavigationGroup(): string
    {
        return __('navigations.groups.masters');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Fieldset::make('general_information')
                ->label(__('labels.fieldsets.general_information.title'))
                ->schema([
                    TextInput::make('name')
                        ->label(__('labels.name'))
                        ->required(),
                    Select::make('state_id')
                        ->label(__('labels.state'))
                        ->relationship('state', 'name')
                        ->required(),
                    TextInput::make('state_code')
                        ->label(__('labels.state_code'))
                        ->required(),
                    Select::make('country_id')
                        ->label(__('labels.country'))
                        ->relationship('country', 'name')
                        ->required(),
                    TextInput::make('country_code')
                        ->label(__('labels.country_code'))
                        ->required()
                        ->maxLength(2),
                ])
                ->columns(2),
            Fieldset::make('geographical_information')
                ->label(__('labels.fieldsets.geographical_information.title'))
                ->schema([
                    TextInput::make('latitude')
                        ->label(__('labels.latitude'))
                        ->required()
                        ->numeric(),
                    TextInput::make('longitude')
                        ->label(__('labels.longitude'))
                        ->required()
                        ->numeric(),
                ])
                ->columns(2),
            Fieldset::make('additional_details')
                ->label(__('labels.fieldsets.additional_details.title'))
                ->schema([
                    Toggle::make('flag')
                        ->label(__('labels.flag'))
                        ->required(),
                    TextInput::make('wikiDataId')
                        ->label(__('labels.wiki_data'))
                        ->default(null),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')
                ->label(__('labels.name'))
                ->searchable(),
            TextColumn::make('state.name')
                ->label(__('labels.state'))
                ->sortable(),
            TextColumn::make('state_code')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('labels.state_code'))
                ->searchable(),
            TextColumn::make('country.name')
                ->label(__('labels.country'))
                ->sortable(),
            TextColumn::make('country_code')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('labels.country_code'))
                ->searchable(),
            TextColumn::make('latitude')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('labels.latitude'))
                ->numeric()
                ->sortable(),
            TextColumn::make('longitude')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('labels.longitude'))
                ->numeric()
                ->sortable(),
            IconColumn::make('flag')
                ->label(__('labels.flag'))
                ->boolean(),
            TextColumn::make('wikiDataId')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('labels.wiki_data'))
                ->searchable(),
            TextColumn::make('created_at')
                ->label(__('labels.created_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('updated_at')
                ->label(__('labels.updated_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ])
            ->filters([
                DateRangeFilter::make('created_at')
                    ->label(__('labels.created_at'))
                    ->schema([
                        DateRangePicker::make('created_at')
                            ->label(__('labels.created_at'))
                            ->extraAttributes(['wire:ignore' => true]),
                    ]),
                SelectFilter::make('country_id')
                    ->label(__('labels.country'))
                    ->options(fn (): array => Country::limit(50)->pluck('name', 'id')->toArray())
                    ->getSearchResultsUsing(fn (string $search): array => Country::where('name', 'like', "%{$search}%")
                        ->limit(50)
                        ->pluck('name', 'id')
                        ->toArray()),
                SelectFilter::make('state_id')
                    ->label(__('labels.state'))
                    ->options(fn (): array => State::limit(50)->pluck('name', 'id')->toArray())
                    ->getSearchResultsUsing(fn (string $search): array => State::where('name', 'like', "%{$search}%")
                        ->limit(50)
                        ->pluck('name', 'id')
                        ->toArray()),
                TernaryFilter::make('flag')->label(__('labels.flag')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCities::route('/')];
    }
}
