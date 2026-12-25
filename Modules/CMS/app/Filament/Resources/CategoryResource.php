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
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\CMS\Enums\StatusEnum;
use Modules\CMS\Filament\Components\Forms\PageConfigurationForm;
use Modules\CMS\Filament\Components\Forms\SectionBuilderForm;
use Modules\CMS\Filament\Components\Forms\SEOMetaForm;
use Modules\CMS\Filament\Forms\Components\DraftUpload;
use Modules\CMS\Filament\RelationManagers\CommentsRelationManager;
use Modules\CMS\Filament\Resources\CategoryResource\Pages\CreateCategory;
use Modules\CMS\Filament\Resources\CategoryResource\Pages\EditCategory;
use Modules\CMS\Filament\Resources\CategoryResource\Pages\ListCategories;
use Modules\CMS\Filament\Resources\CategoryResource\Pages\ViewCategory;
use Modules\CMS\Filament\Resources\CategoryResource\RelationManagers\ChildsRelationManager;
use Modules\CMS\Models\Category;
use Modules\Filament\Forms\Components\SelectTree;
use Modules\Filament\Forms\UploadHelp;
use Modules\Filament\Resources\AuthorizedResource;

class CategoryResource extends AuthorizedResource
{
    use Translatable;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-file-list-2-line';

    protected static ?int $navigationSort = 10;

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.labels.category');
    }

    public static function getModelLabel(): string
    {
        return __('cms::navigations.singular.category');
    }

    public static function getNavigationGroup(): string
    {
        return __('cms::navigations.groups.blog_management');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()
                ->schema([
                    Tab::make(__('cms::tabs.page_configuration'))
                        ->label(__('cms::tabs.page_configuration'))
                        ->schema([
                            Fieldset::make('general')
                                ->label(__('cms::labels.fieldsets.general.title'))
                                ->schema([
                                    PageConfigurationForm::make('is_page', '/category/'),
                                    Toggle::make('has_sections')
                                        ->label(__('cms::labels.has_sections'))
                                        ->lazy()
                                        ->required(),
                                    SelectTree::make('parent_id')
                                        ->label(__('cms::labels.parent.title'))
                                        ->relationship('parent', 'title'),
                                    Textarea::make('message')->label(__('cms::labels.message')),
                                ])
                                ->columns([
                                    'default' => 1,
                                    'lg' => 2,
                                ]),
                            Fieldset::make('media')
                                ->label(__('cms::labels.fieldsets.media.title'))
                                ->schema([
                                    DraftUpload::make('attachments.images')
                                        ->storeFiles(false)
                                        ->visibility('private')
                                        ->maxFiles(10)
                                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => (string) Str::uuid() . '.' . strtolower($file->getClientOriginalExtension()))
                                        ->label(__('cms::labels.images'))
                                        ->hidden(fn (Get $get): bool => ! $get('is_page'))
                                        ->acceptedFileTypes([
                                            'image/jpeg',
                                            'image/png',
                                        ])
                                        ->helperText(fn ($component): string => UploadHelp::for(
                                            $component,
                                            protected: true,
                                            context: __('filament-infrastructure::messages.upload.scan_required')
                                        ))
                                        ->multiple(),
                                    DraftUpload::make('attachments.documents')
                                        ->storeFiles(false)
                                        ->visibility('private')
                                        ->maxFiles(10)
                                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => (string) Str::uuid() . '.' . strtolower($file->getClientOriginalExtension()))
                                        ->label(__('cms::labels.documents'))
                                        ->hidden(fn (Get $get): bool => ! $get('is_page'))
                                        ->acceptedFileTypes(['application/pdf'])
                                        ->maxSize(10240)
                                        ->helperText(fn ($component): string => UploadHelp::for(
                                            $component,
                                            protected: true,
                                            context: __('filament-infrastructure::messages.upload.scan_required')
                                        ))
                                        ->multiple(),
                                    RichEditor::make('description')
                                        ->label(__('cms::labels.description'))
                                        ->columnSpanFull(),
                                ]),
                        ]),
                    Tab::make(__('cms::tabs.seo_meta'))
                        ->label(__('cms::tabs.seo_meta'))
                        ->hidden(fn (Get $get): bool => ! $get('is_page'))
                        ->schema([SEOMetaForm::make()]),
                    Tab::make(__('cms::tabs.sections'))
                        ->label(__('cms::tabs.sections'))
                        ->hidden(fn (Get $get): bool => ! $get('has_sections'))
                        ->schema([SectionBuilderForm::make()]),
                ])
                ->columns(2)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')
                ->label(__('cms::labels.title'))
                ->searchable(),
            TextColumn::make('status')
                ->state(fn ($record): StatusEnum|string => StatusEnum::tryFrom(strtolower((string) $record->status)) ?? (string) $record->status)
                ->label(__('cms::labels.status'))
                ->badge()
                ->searchable(),
            IconColumn::make('is_page')
                ->label(__('cms::labels.is_page'))
                ->boolean(),
            IconColumn::make('has_comments')
                ->label(__('cms::labels.has_comments'))
                ->boolean(),
            TextColumn::make('parent.title')
                ->label(__('cms::labels.parent.title'))
                ->sortable(),
            TextColumn::make('childs_count')
                ->label(__('cms::labels.childs_count'))
                ->numeric()
                ->counts('childs'),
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
                SelectFilter::make('status')
                    ->label(__('cms::labels.status'))
                    ->options(StatusEnum::class),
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
        return [
            ChildsRelationManager::class,
            CommentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'view' => ViewCategory::route('/{record}'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
