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
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\Base\Models\Country;
use Modules\Base\Models\State;
use Modules\Filament\Central\Resources\StateResource\Pages\ManageStates;
use Modules\Filament\Resources\AuthorizedResource;

class StateResource extends AuthorizedResource
{
    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $model = State::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-government-line';

    protected static ?int $navigationSort = 13;

    public static function getNavigationLabel(): string
    {
        return __('navigations.labels.states');
    }

    public static function getModelLabel(): string
    {
        return __('navigations.singular.state');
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
            Fieldset::make('additional_information')
                ->label(__('labels.fieldsets.additional_information.title'))
                ->schema([
                    TextInput::make('fips_code')
                        ->label(__('labels.fips_code'))
                        ->default(null),
                    TextInput::make('iso2')
                        ->label(__('labels.iso2'))
                        ->default(null),
                    TextInput::make('type')
                        ->label(__('labels.type'))
                        ->maxLength(191)
                        ->default(null),
                ])
                ->columns(2),
            Fieldset::make('geographical_information')
                ->label(__('labels.fieldsets.geographical_information.title'))
                ->schema([
                    TextInput::make('latitude')
                        ->label(__('labels.latitude'))
                        ->numeric()
                        ->default(null),
                    TextInput::make('longitude')
                        ->label(__('labels.longitude'))
                        ->numeric()
                        ->default(null),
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
            TextColumn::make('country.name')
                ->label(__('labels.country'))
                ->sortable(),
            TextColumn::make('country_code')
                ->label(__('labels.country_code'))
                ->searchable(),
            TextColumn::make('fips_code')
                ->label(__('labels.fips_code'))
                ->searchable(),
            TextColumn::make('iso2')
                ->label(__('labels.iso2'))
                ->searchable(),
            TextColumn::make('type')
                ->label(__('labels.type'))
                ->searchable(),
            TextColumn::make('latitude')
                ->label(__('labels.latitude'))
                ->numeric()
                ->sortable(),
            TextColumn::make('longitude')
                ->label(__('labels.longitude'))
                ->numeric()
                ->sortable(),
            IconColumn::make('flag')
                ->label(__('labels.flag'))
                ->boolean(),
            TextColumn::make('wikiDataId')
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
                DateRangeFilter::make('created_at')->label(__('labels.created_at')),
                SelectFilter::make('country_id')
                    ->label(__('labels.country'))
                    ->options(fn (): array => Country::limit(50)->pluck('name', 'id')->toArray())
                    ->getSearchResultsUsing(fn (string $search): array => Country::where('name', 'like', "%{$search}%")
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
        return ['index' => ManageStates::route('/')];
    }
}
