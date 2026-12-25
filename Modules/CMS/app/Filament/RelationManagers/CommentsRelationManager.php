<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\Filament\Tables\HasScopedResizableColumns;

class CommentsRelationManager extends RelationManager
{
    use HasScopedResizableColumns;

    protected static string $relationship = 'comments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('cms::labels.comments');
    }

    /**
     * @param Page|Post|Category|ReusableSection $ownerRecord
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->has_comments === true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Toggle::make('approved')
                ->label(__('cms::labels.approved'))
                ->columnSpanFull()
                ->required(),
            Select::make('user_id')
                ->label(__('cms::labels.user'))
                ->relationship('user', 'name'),
            Select::make('parent_id')
                ->label(__('cms::labels.parent.title'))
                ->relationship('parent', 'name'),
            TextInput::make('name')->label(__('cms::labels.name')),
            TextInput::make('email')
                ->label(__('cms::labels.email'))
                ->email(),
            Textarea::make('message')
                ->label(__('cms::labels.message'))
                ->columnSpanFull()
                ->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('user_id')
            ->columns([
                TextColumn::make('user.name')
                    ->label(__('cms::labels.user'))
                    ->description(fn (Model $record): string => $record->message ?? ''),
                TextColumn::make('parent.name')->label(__('cms::labels.parent.title')),
                TextColumn::make('name')->label(__('cms::labels.name')),
                TextColumn::make('email')->label(__('cms::labels.email')),
                IconColumn::make('approved')
                    ->label(__('cms::labels.approved'))
                    ->boolean(),
                TextColumn::make('approved_at')
                    ->label(__('cms::labels.approved_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('replies_count')
                    ->label(__('cms::labels.replies_count'))
                    ->numeric()
                    ->counts('replies'),
            ])
            ->filters([DateRangeFilter::make('created_at')->label(__('cms::labels.created_at'))])
            ->headerActions([CreateAction::make()])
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
