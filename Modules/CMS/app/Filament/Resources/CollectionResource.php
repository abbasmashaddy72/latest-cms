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
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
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
use Illuminate\Support\Str;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Filament\Resources\CollectionResource\Pages\CreateCollection;
use Modules\CMS\Filament\Resources\CollectionResource\Pages\EditCollection;
use Modules\CMS\Filament\Resources\CollectionResource\Pages\ListCollections;
use Modules\CMS\Filament\Resources\CollectionResource\Pages\ViewCollection;
use Modules\CMS\Models\Collection;
use Modules\CMS\Rules\SafeMedia;
use Modules\CMS\Services\BlockCatalog;
use Modules\Filament\Forms\UploadHelp;
use Modules\Filament\Resources\AuthorizedResource;

class CollectionResource extends AuthorizedResource
{
    use Translatable;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $model = Collection::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-folders-line';

    protected static ?int $navigationSort = 13;

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.labels.collection');
    }

    public static function getModelLabel(): string
    {
        return __('cms::navigations.singular.collection');
    }

    public static function getNavigationGroup(): string
    {
        return __('cms::navigations.groups.content_management');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Fieldset::make('collection_config')
                ->label(__('cms::labels.fieldsets.collection_config.title'))
                ->schema([
                    Select::make('block_type_id')
                        ->label(__('cms::labels.block_type'))
                        ->relationship('blockType', 'name', fn (Builder $query): Builder => $query->where('is_active', true)->whereIn('block_name', config('cms.blocks')))
                        ->preload()
                        ->reactive()
                        ->required(),
                    TextInput::make('name')
                        ->label(__('cms::labels.name'))
                        ->hint(__('cms::messages.name_hint'))
                        ->required(),
                    Toggle::make('is_active')
                        ->label(__('cms::labels.is_active'))
                        ->default(true)
                        ->inline(false)
                        ->required(),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ]),
            Fieldset::make('collection_details')
                ->label(__('cms::labels.fieldsets.collection_details.title'))
                ->schema([
                    TextInput::make('title')
                        ->label(__('cms::labels.title'))
                        ->hidden(fn (Get $get) => $get('block_type_id') !== null ? ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_title') : false)
                        ->required(fn (Get $get) => $get('block_type_id') !== null ? app(BlockCatalog::class)->supports($get('block_type_id'), 'has_title') : false),
                    TextInput::make('numeric_data')
                        ->label(__('cms::labels.numeric_data'))
                        ->hidden(fn (Get $get) => $get('block_type_id') !== null ? ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_numeric_data') : false)
                        ->required(fn (Get $get) => $get('block_type_id') !== null ? app(BlockCatalog::class)->supports($get('block_type_id'), 'has_numeric_data') : false),
                    TextInput::make('button_text')
                        ->label(__('cms::labels.button_text'))
                        ->hidden(fn (Get $get) => $get('block_type_id') !== null ? ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_button_text') : false)
                        ->required(fn (Get $get) => $get('block_type_id') !== null ? app(BlockCatalog::class)->supports($get('block_type_id'), 'has_button_text') : false),
                    TextInput::make('url')
                        ->label(__('cms::labels.url'))
                        ->hidden(fn (Get $get) => $get('block_type_id') !== null ? ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_url') : false)
                        ->maxLength(2048),
                    IconPicker::make('icon')
                        ->label(__('cms::labels.icon'))
                        ->hidden(fn (Get $get) => $get('block_type_id') !== null ? ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_icon') : false)
                        ->required(fn (Get $get) => $get('block_type_id') !== null ? app(BlockCatalog::class)->supports($get('block_type_id'), 'has_icon') : false)
                        ->columns([
                            'default' => 1,
                            'md' => 2,
                            'xl' => 3,
                            '2xl' => 5,
                        ]),
                    Textarea::make('message')
                        ->label(__('cms::labels.message'))
                        ->hidden(fn (Get $get) => $get('block_type_id') !== null ? ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_message') : false)
                        ->required(fn (Get $get) => $get('block_type_id') !== null ? app(BlockCatalog::class)->supports($get('block_type_id'), 'has_message') : false)
                        ->columnSpan(2),
                    SpatieMediaLibraryFileUpload::make('images_multiple')
                        ->visibility('private')
                        ->disk(fn (): string => PrivateStorage::disk())
                        ->maxFiles(10)
                        ->rules([new SafeMedia])
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => (string) Str::uuid() . '.' . strtolower($file->getClientOriginalExtension()))
                        ->label(__('cms::labels.images_multiple'))
                        ->collection('images')
                        ->live()
                        ->maxSize(fn (): int => min(20480, intdiv((int) config('security.upload_max_bytes', 10485760), 1024)))
                        ->acceptedFileTypes([
                            'image/jpeg',
                            'image/png',
                        ])
                        ->helperText(fn ($component): string => UploadHelp::for($component, protected: true, context: __('filament-infrastructure::messages.upload.scan_required')))
                        ->multiple(true)
                        ->hidden(fn (Get $get) => $get('block_type_id') === null || ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_multiple_images'))
                        ->required(fn (Get $get) => $get('block_type_id') !== null && app(BlockCatalog::class)->supports($get('block_type_id'), 'has_image'))
                        ->reactive(),
                    SpatieMediaLibraryFileUpload::make('images_single')
                        ->visibility('private')
                        ->disk(fn (): string => PrivateStorage::disk())
                        ->maxFiles(10)
                        ->rules([new SafeMedia])
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => (string) Str::uuid() . '.' . strtolower($file->getClientOriginalExtension()))
                        ->label(__('cms::labels.images_single'))
                        ->collection('image')
                        ->live()
                        ->maxSize(fn (): int => min(20480, intdiv((int) config('security.upload_max_bytes', 10485760), 1024)))
                        ->acceptedFileTypes([
                            'image/jpeg',
                            'image/png',
                        ])
                        ->helperText(fn ($component): string => UploadHelp::for($component, protected: true, context: __('filament-infrastructure::messages.upload.scan_required')))
                        ->multiple(false)
                        ->hidden(fn (Get $get) => $get('block_type_id') === null || ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_image') || app(BlockCatalog::class)->supports($get('block_type_id'), 'has_multiple_images'))
                        ->required(fn (Get $get) => $get('block_type_id') !== null && app(BlockCatalog::class)->supports($get('block_type_id'), 'has_image'))
                        ->reactive(),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    '2xl' => 4,
                ]),
            SpatieMediaLibraryFileUpload::make('document')
                ->label(__('cms::labels.documents'))
                ->collection('documents')
                ->visibility('private')
                ->disk(fn (): string => PrivateStorage::disk())
                ->disk(fn (): string => PrivateStorage::disk())
                ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => (string) Str::uuid() . '.pdf')
                ->acceptedFileTypes(['application/pdf'])
                ->maxSize(10240)
                ->rules([new SafeMedia])
                ->hidden(fn (Get $get) => ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_download_button'))
                ->columnSpanFull(),
            RichEditor::make('description')
                ->label(__('cms::labels.description'))
                ->hidden(fn (Get $get) => $get('block_type_id') !== null ? ! app(BlockCatalog::class)->supports($get('block_type_id'), 'has_description') : false)
                ->required(fn (Get $get) => $get('block_type_id') !== null ? app(BlockCatalog::class)->supports($get('block_type_id'), 'has_description') : false)
                ->columnSpanFull(),
        ])
            ->columns([
                'default' => 1,
                'md' => 2,
                '2xl' => 5,
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')
                ->label(__('cms::labels.name'))
                ->searchable(),
            TextColumn::make('blockType.name')
                ->label(__('cms::labels.block_type'))
                ->searchable(),
            TextColumn::make('title')
                ->label(__('cms::labels.title'))
                ->searchable(),
            TextColumn::make('button_text')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('cms::labels.button_text'))
                ->searchable(),
            TextColumn::make('url')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('cms::labels.url'))
                ->searchable(),
            TextColumn::make('numeric_data')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('cms::labels.numeric_data'))
                ->searchable(),
            IconColumn::make('icon')
                ->label(__('cms::labels.icon'))
                ->extraAttributes(['role' => 'img', 'aria-label' => __('cms::labels.icon')])
                ->placeholder('—'),
            TextColumn::make('order')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('cms::labels.order'))
                ->numeric()
                ->sortable(),
            Tables\Columns\IconColumn::make('is_active')
                ->label(__('cms::labels.is_active'))
                ->boolean(),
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
                SelectFilter::make('block_type_id')
                    ->label(__('cms::labels.block_type'))
                    ->relationship('blockType', 'name', fn (Builder $query): Builder => $query->where('is_active', true)->whereIn('block_name', config('cms.blocks'))),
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

    public static function getPages(): array
    {
        return [
            'index' => ListCollections::route('/'),
            'create' => CreateCollection::route('/create'),
            'view' => ViewCollection::route('/{record}'),
            'edit' => EditCollection::route('/{record}/edit'),
        ];
    }

    /**
     * @return Builder<Collection>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('media')->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
