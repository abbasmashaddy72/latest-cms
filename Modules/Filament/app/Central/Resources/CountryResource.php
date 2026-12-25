<?php

declare(strict_types=1);

namespace Modules\Filament\Central\Resources;

use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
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
use Modules\Filament\Central\Resources\CountryResource\Pages\ManageCountries;
use Modules\Filament\Resources\AuthorizedResource;

class CountryResource extends AuthorizedResource
{
    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $model = Country::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-earth-line';

    protected static ?int $navigationSort = 10;

    public static function getNavigationLabel(): string
    {
        return __('navigations.labels.countries');
    }

    public static function getModelLabel(): string
    {
        return __('navigations.singular.country');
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
                        ->required()
                        ->maxLength(100),
                    TextInput::make('iso3')
                        ->label(__('labels.iso3'))
                        ->maxLength(3)
                        ->default(null),
                    TextInput::make('numeric_code')
                        ->label(__('labels.numeric_code'))
                        ->maxLength(3)
                        ->default(null),
                    TextInput::make('iso2')
                        ->label(__('labels.iso2'))
                        ->maxLength(2)
                        ->default(null),
                    TextInput::make('phonecode')
                        ->label(__('labels.phonecode'))
                        ->tel()
                        ->default(null),
                ])
                ->columns(2),
            Fieldset::make('additional_information')
                ->label(__('labels.fieldsets.additional_information.title'))
                ->schema([
                    TextInput::make('capital')
                        ->label(__('labels.capital'))
                        ->default(null),
                    TextInput::make('currency')
                        ->label(__('labels.currency.title'))
                        ->default(null),
                    TextInput::make('currency_name')
                        ->label(__('labels.currency.name'))
                        ->default(null),
                    TextInput::make('currency_symbol')
                        ->label(__('labels.currency.symbol'))
                        ->default(null),
                    TextInput::make('tld')
                        ->label(__('labels.tld'))
                        ->default(null),
                ])
                ->columns(2),
            Fieldset::make('location_information')
                ->label(__('labels.fieldsets.location_information.title'))
                ->schema([
                    TextInput::make('native')
                        ->label(__('labels.native'))
                        ->default(null),
                    TextInput::make('region')
                        ->label(__('labels.region'))
                        ->default(null),
                    TextInput::make('region_id')
                        ->label(__('labels.region'))
                        ->numeric()
                        ->default(null),
                    TextInput::make('subregion')
                        ->label(__('labels.subregion'))
                        ->default(null),
                    TextInput::make('subregion_id')
                        ->label(__('labels.subregion'))
                        ->numeric()
                        ->default(null),
                    TextInput::make('nationality')
                        ->label(__('labels.nationality'))
                        ->default(null),
                ])
                ->columns(2),
            Fieldset::make('timezone_information')
                ->label(__('labels.fieldsets.timezone_information.title'))
                ->schema([self::structuredJsonTextarea('timezones', __('labels.timezones'))])
                ->columns(1),
            Fieldset::make('translation_information')
                ->label(__('labels.fieldsets.translation_information.title'))
                ->schema([self::structuredJsonTextarea('translations', __('labels.translations'))])
                ->columns(1),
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
                    TextInput::make('emoji')
                        ->label(__('labels.emoji'))
                        ->maxLength(191)
                        ->default(null),
                    TextInput::make('emojiU')
                        ->label(__('labels.emoji_u'))
                        ->maxLength(191)
                        ->default(null),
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
            TextColumn::make('iso3')
                ->label(__('labels.iso3'))
                ->searchable(),
            TextColumn::make('numeric_code')
                ->label(__('labels.numeric_code'))
                ->searchable(),
            TextColumn::make('iso2')
                ->label(__('labels.iso2'))
                ->searchable(),
            TextColumn::make('phonecode')
                ->label(__('labels.phonecode'))
                ->searchable(),
            TextColumn::make('capital')
                ->label(__('labels.capital'))
                ->searchable(),
            TextColumn::make('currency')
                ->label(__('labels.currency.title'))
                ->searchable(),
            TextColumn::make('currency_name')
                ->label(__('labels.currency.name'))
                ->searchable(),
            TextColumn::make('currency_symbol')
                ->label(__('labels.currency.symbol'))
                ->searchable(),
            TextColumn::make('tld')
                ->label(__('labels.tld'))
                ->searchable(),
            TextColumn::make('native')
                ->label(__('labels.native'))
                ->searchable(),
            TextColumn::make('region')
                ->label(__('labels.region'))
                ->searchable(),
            TextColumn::make('region_id')
                ->label(__('labels.region'))
                ->numeric()
                ->sortable(),
            TextColumn::make('subregion')
                ->label(__('labels.subregion'))
                ->searchable(),
            TextColumn::make('subregion_id')
                ->label(__('labels.subregion'))
                ->numeric()
                ->sortable(),
            TextColumn::make('nationality')
                ->label(__('labels.nationality'))
                ->searchable(),
            TextColumn::make('latitude')
                ->label(__('labels.latitude'))
                ->numeric()
                ->sortable(),
            TextColumn::make('longitude')
                ->label(__('labels.longitude'))
                ->numeric()
                ->sortable(),
            TextColumn::make('emoji')
                ->label(__('labels.emoji'))
                ->searchable(),
            TextColumn::make('emojiU')
                ->label(__('labels.emoji_u'))
                ->searchable(),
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
                SelectFilter::make('region')
                    ->label(__('labels.region'))
                    ->options(Country::query()
                        ->whereNotNull('region')
                        ->pluck('region', 'region')
                        ->toArray()),
                SelectFilter::make('subregion')
                    ->label(__('labels.subregion'))
                    ->options(Country::query()
                        ->whereNotNull('subregion')
                        ->pluck('subregion', 'subregion')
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
        return ['index' => ManageCountries::route('/')];
    }

    /**
     * Geography JSON columns are array-cast by the Country model. A plain
     * Textarea cannot hydrate an array without rendering "[object Object]".
     * Keep the persisted state as an array and edit it as readable JSON.
     */
    private static function structuredJsonTextarea(string $name, string $label): Textarea
    {
        return Textarea::make($name)
            ->label($label)
            ->rows(8)
            ->columnSpanFull()
            ->helperText(__('filament-infrastructure::messages.country_json_help'))
            ->formatStateUsing(static function (mixed $state): ?string {
                if ($state === null) {
                    return null;
                }

                if (is_string($state)) {
                    return $state;
                }

                return json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            })
            ->rules([
                'nullable',
                'json',
                static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $decoded = json_decode((string) $value, true);

                    if (json_last_error() === JSON_ERROR_NONE && ! is_array($decoded)) {
                        $fail('The :attribute field must contain a JSON array or object.');
                    }
                },
            ])
            ->dehydrateStateUsing(static fn (?string $state): ?array => $state === null || trim($state) === ''
                    ? null
                    : json_decode($state, true, 512, JSON_THROW_ON_ERROR));
    }
}
