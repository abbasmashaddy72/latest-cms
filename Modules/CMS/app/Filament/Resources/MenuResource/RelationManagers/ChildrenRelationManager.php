<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\MenuResource\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Guava\IconPicker\Forms\Components\IconPicker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\RelationManagers\Concerns\Translatable;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\CMS\Enums\MenuTypeEnum;
use Modules\CMS\Models\Menu;
use Modules\Filament\Tables\HasScopedResizableColumns;

/**
 * @property Menu $ownerRecord
 */
class ChildrenRelationManager extends RelationManager
{
    use HasScopedResizableColumns;
    use Translatable;

    protected static bool $isLazy = false;

    protected static string $relationship = 'children';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('cms::labels.childrens');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Fieldset::make('menu_details')
                ->label(__('cms::labels.fieldsets.menu_details.title'))
                ->schema([
                    TextInput::make('name')
                        ->label(__('cms::labels.name'))
                        ->required(),
                    TextInput::make('url')->label(__('cms::labels.url')),
                    Hidden::make('type')->default(fn (): string => $this->ownerRecord->type->value),
                    IconPicker::make('icon')
                        ->label(__('cms::labels.icon'))
                        ->sets(['remix'])
                        ->columns([
                            'default' => 1,
                            'md' => 2,
                            'xl' => 3,
                            '2xl' => 5,
                        ])->columnSpanFull(),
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
                        ->default(0),
                ])
                ->columnSpan(1)
                ->columns(2),
        ])
            ->columns(1);
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->withoutGlobalScopes([SoftDeletingScope::class]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('cms::labels.name'))
                    ->searchable(),
                TextColumn::make('url')
                    ->label(__('cms::labels.url'))
                    ->searchable(),
                IconColumn::make('is_external')
                    ->label(__('cms::labels.is_external'))
                    ->boolean(),
                TextColumn::make('type')
                    ->label(__('cms::labels.type'))
                    ->searchable()
                    ->badge(),
                IconColumn::make('icon')
                    ->label(__('cms::labels.icon'))
                    ->searchable(),
                TextColumn::make('order')
                    ->label(__('cms::labels.order'))
                    ->numeric()
                    ->sortable(),
                IconColumn::make('is_active')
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
                SelectFilter::make('type')
                    ->label(__('cms::labels.type'))
                    ->options(MenuTypeEnum::class),
                TernaryFilter::make('is_active')->label(__('cms::labels.is_active')),
            ])
            ->headerActions([
                LocaleSwitcher::make(),
                CreateAction::make(),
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
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
