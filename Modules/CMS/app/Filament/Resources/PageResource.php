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
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\CMS\Enums\StatusEnum;
use Modules\CMS\Filament\Components\Forms\HeroSectionForm;
use Modules\CMS\Filament\Components\Forms\PageConfigurationForm;
use Modules\CMS\Filament\Components\Forms\SectionBuilderForm;
use Modules\CMS\Filament\Components\Forms\SEOMetaForm;
use Modules\CMS\Filament\Components\Tables\Actions\VisitAction;
use Modules\CMS\Filament\RelationManagers\CommentsRelationManager;
use Modules\CMS\Filament\Resources\PageResource\Pages\CreatePage;
use Modules\CMS\Filament\Resources\PageResource\Pages\EditPage;
use Modules\CMS\Filament\Resources\PageResource\Pages\ListPages;
use Modules\CMS\Filament\Resources\PageResource\Pages\ViewPage;
use Modules\CMS\Models\Page;
use Modules\Filament\Resources\AuthorizedResource;

class PageResource extends AuthorizedResource
{
    use Translatable;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-file-list-line';

    protected static ?int $navigationSort = 16;

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.labels.page');
    }

    public static function getModelLabel(): string
    {
        return __('cms::navigations.singular.page');
    }

    public static function getNavigationGroup(): string
    {
        return __('cms::navigations.groups.content_management');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()
                ->schema([
                    Tab::make(__('cms::tabs.page_configuration'))
                        ->label(__('cms::tabs.page_configuration'))
                        ->schema([PageConfigurationForm::make('is_front_page')]),
                    Tab::make(__('cms::tabs.seo_meta'))
                        ->label(__('cms::tabs.seo_meta'))
                        ->schema([SEOMetaForm::make()]),
                    Tab::make(__('cms::tabs.hero_section'))
                        ->label(__('cms::tabs.hero_section'))
                        ->hidden(fn (Get $get): bool => ! $get('is_front_page'))
                        ->schema([HeroSectionForm::make()]),
                    Tab::make(__('cms::tabs.content'))
                        ->label(__('cms::tabs.content'))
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
            IconColumn::make('is_front_page')
                ->label(__('cms::labels.is_front_page'))
                ->boolean(),
            IconColumn::make('has_comments')
                ->label(__('cms::labels.has_comments'))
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
                SelectFilter::make('status')
                    ->label(__('cms::labels.status'))
                    ->options(StatusEnum::class),
                TernaryFilter::make('is_front_page')->label(__('cms::labels.is_front_page')),
                TernaryFilter::make('has_comments')->label(__('cms::labels.has_comments')),
                Filter::make('created_at')
                    ->label(__('cms::labels.created_at'))
                    ->schema([
                        DatePicker::make('created_from')->label(__('cms::labels.created_from')),
                        DatePicker::make('created_until')->label(__('cms::labels.created_until')),
                    ])
                    ->query(function (Builder $query, array $data) {
                        return $query->when($data['created_from'], fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date))
                            ->when($data['created_until'], fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                    ForceDeleteAction::make(),
                    RestoreAction::make(),
                ]),
                VisitAction::make(),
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
        return [CommentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'view' => ViewPage::route('/{record}'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
