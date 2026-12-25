<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\CategoryResource\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\RichEditor;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\RelationManagers\Concerns\Translatable;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\CMS\Enums\StatusEnum;
use Modules\CMS\Filament\Components\Forms\PageConfigurationForm;
use Modules\Filament\Forms\Components\SelectTree;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ChildsRelationManager extends RelationManager
{
    use HasScopedResizableColumns;
    use Translatable;

    protected static string $relationship = 'childs';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('cms::labels.childrens');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Fieldset::make('page_settings')
                ->label(__('cms::labels.fieldsets.page_settings.title'))
                ->schema([
                    PageConfigurationForm::make('is_page', '/category/'),
                    SelectTree::make('parent_id')
                        ->label(__('cms::labels.parent.title'))
                        ->default(fn (RelationManager $livewire) => $livewire->getOwnerRecord()->getAttribute('id'))
                        ->relationship('parent', 'title'),
                ]),
            Fieldset::make('content')
                ->label(__('cms::labels.fieldsets.content.title'))
                ->schema([
                    RichEditor::make('description')
                        ->label(__('cms::labels.description'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('title')
            ->columns([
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
            ->headerActions([
                CreateAction::make(),
                LocaleSwitcher::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                ForceDeleteAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->withoutGlobalScopes([SoftDeletingScope::class]));
    }
}
