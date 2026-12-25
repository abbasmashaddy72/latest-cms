<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources;

use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Guava\IconPicker\Forms\Components\IconPicker;
use Guava\IconPicker\Tables\Columns\IconColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\CMS\Enums\MenuTypeEnum;
use Modules\CMS\Filament\Resources\MenuResource\Pages\CreateMenu;
use Modules\CMS\Filament\Resources\MenuResource\Pages\EditMenu;
use Modules\CMS\Filament\Resources\MenuResource\Pages\ListMenus;
use Modules\CMS\Filament\Resources\MenuResource\Pages\ViewMenu;
use Modules\CMS\Filament\Resources\MenuResource\RelationManagers\ChildrenRelationManager;
use Modules\CMS\Models\Menu;
use Modules\Filament\Forms\Components\SelectTree;
use Modules\Filament\Resources\AuthorizedResource;

class MenuResource extends AuthorizedResource
{
    use Translatable;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $model = Menu::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-menu-3-line';

    protected static ?int $navigationSort = 10;

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.labels.menu');
    }

    public static function getModelLabel(): string
    {
        return __('cms::navigations.singular.menu');
    }

    public static function getNavigationGroup(): string
    {
        return __('cms::navigations.groups.content_management');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Fieldset::make('menu_details')
                ->label(__('cms::labels.fieldsets.menu_details.title'))
                ->schema([
                    TextInput::make('name')
                        ->label(__('cms::labels.name'))
                        ->required(),
                    TextInput::make('url')
                        ->label(__('cms::labels.url'))
                        ->url(fn (Get $get): bool => ! is_null($get('parent_id'))),
                    Select::make('type')
                        ->label(__('cms::labels.type'))
                        ->options(MenuTypeEnum::class)
                        ->reactive()
                        ->searchable(false)
                        ->required(),
                    IconPicker::make('icon')
                        ->label(__('cms::labels.icon'))
                        ->columns([
                            'default' => 1,
                            'md' => 2,
                            'xl' => 3,
                            '2xl' => 5,
                        ]),
                ])
                ->columnSpan(1)
                ->columns(2),
            Fieldset::make('menu_config')
                ->label(__('cms::labels.fieldsets.menu_config.title'))
                ->schema([
                    Toggle::make('is_external')
                        ->label(__('cms::labels.is_external'))
                        ->required(),
                    Toggle::make('is_active')
                        ->label(__('cms::labels.is_active'))
                        ->default(true)
                        ->required(),
                    TextInput::make('order')
                        ->label(__('cms::labels.order'))
                        ->required()
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(10000)
                        ->default(0),
                    SelectTree::make('parent_id')
                        ->label(__('cms::labels.parent.title'))
                        ->relationship('parent', 'name')
                        ->getOptionLabelFromRecordUsing(function (Menu $record, $livewire) {
                            $translatedTitle = $record->getTranslation('name', $livewire->activeLocale);

                            return $translatedTitle ?? $record->name;
                        })
                        ->searchable(false)
                        ->reactive()
                        ->default(null),
                ])
                ->columnSpan(1)
                ->columns(2),
        ])
            ->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('cms::labels.fieldsets.menu_details.title'))
                ->schema([
                    TextEntry::make('name')
                        ->label(__('cms::labels.name'))
                        ->placeholder('—'),
                    TextEntry::make('url')
                        ->wrap()
                        ->label(__('cms::labels.url'))
                        ->placeholder('—')
                        ->copyable()
                        ->columnSpanFull(),
                    TextEntry::make('type')
                        ->label(__('cms::labels.type'))
                        ->badge()
                        ->placeholder('—'),
                    TextEntry::make('parent.name')
                        ->label(__('cms::labels.parent.title'))
                        ->placeholder('—'),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ]),
            Section::make(__('cms::labels.fieldsets.menu_config.title'))
                ->schema([
                    IconEntry::make('is_active')
                        ->label(__('cms::labels.is_active'))
                        ->boolean(),
                    IconEntry::make('is_external')
                        ->label(__('cms::labels.is_external'))
                        ->boolean(),
                    TextEntry::make('order')
                        ->label(__('cms::labels.order'))
                        ->placeholder('—')
                        ->numeric(decimalPlaces: 0),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')
                ->label(__('cms::labels.name'))
                ->searchable(),
            TextColumn::make('url')
                ->label(__('cms::labels.url'))
                ->searchable(),
            Tables\Columns\IconColumn::make('is_external')
                ->label(__('cms::labels.is_external'))
                ->boolean(),
            TextColumn::make('type')
                ->label(__('cms::labels.type'))
                ->badge()
                ->searchable(),
            IconColumn::make('icon')
                ->label(__('cms::labels.icon'))
                ->extraAttributes(['role' => 'img', 'aria-label' => __('cms::labels.icon')])
                ->placeholder('—'),
            TextColumn::make('order')
                ->label(__('cms::labels.order'))
                ->numeric()
                ->sortable(),
            Tables\Columns\IconColumn::make('is_active')
                ->label(__('cms::labels.is_active'))
                ->boolean(),
            TextColumn::make('parent.name')
                ->label(__('cms::labels.parent.title'))
                ->sortable(),
            TextColumn::make('deleted_at')
                ->label(__('cms::labels.deleted_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('created_at')
                ->label(__('cms::labels.created_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('updated_at')
                ->label(__('cms::labels.updated_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ])
            ->filters([
                TrashedFilter::make(),
                DateRangeFilter::make('created_at')->label(__('cms::labels.created_at')),
                SelectFilter::make('type')
                    ->label(__('cms::labels.type'))
                    ->options(MenuTypeEnum::class),
                TernaryFilter::make('is_active')->label(__('cms::labels.is_active')),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                    ForceDeleteAction::make(),
                    RestoreAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [ChildrenRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenus::route('/'),
            'create' => CreateMenu::route('/create'),
            'view' => ViewMenu::route('/{record}'),
            'edit' => EditMenu::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
