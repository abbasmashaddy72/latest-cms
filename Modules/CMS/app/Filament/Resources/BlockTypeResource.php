<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\CMS\Filament\Resources\BlockTypeResource\Pages\ManageBlockTypes;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Services\BlockCatalog;
use Modules\Filament\Resources\AuthorizedResource;

class BlockTypeResource extends AuthorizedResource
{
    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $model = BlockType::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-code-box-line';

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $isDiscovered = false;

    protected static ?int $navigationSort = 13;

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.labels.block_types');
    }

    public static function getModelLabel(): string
    {
        return __('cms::navigations.singular.block_type');
    }

    public static function getNavigationGroup(): string
    {
        return __('cms::navigations.groups.general_settings');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('cms::labels.website.block'))
                ->description(__('cms::labels.website.registry_help'))
                ->schema([
                    TextInput::make('name')
                        ->label(__('cms::labels.website.name'))
                        ->required()
                        ->maxLength(150),
                    Toggle::make('is_active')->label(__('cms::labels.website.enabled')),
                    TextInput::make('block_name')
                        ->label(__('cms::labels.website.block_key'))
                        ->disabled()
                        ->dehydrated(false),
                    TextEntry::make('vue_component')
                        ->label(__('cms::labels.website.vue_component'))
                        ->state(fn (?BlockType $record): string => app(BlockCatalog::class)->definition($record?->block_name)['component'] ?? ''),
                    Textarea::make('description')
                        ->label(__('cms::labels.website.description'))
                        ->maxLength(2000)
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')
                ->label(__('cms::labels.website.name'))
                ->searchable(),
            TextColumn::make('block_name')
                ->label(__('cms::labels.website.block_key'))
                ->searchable(),
            TextColumn::make('vue_component')
                ->label(__('cms::labels.website.vue_component'))
                ->getStateUsing(fn (BlockType $record): string => app(BlockCatalog::class)->definition($record->block_name)['component'] ?? '')
                ->toggleable(),
            IconColumn::make('is_active')
                ->label(__('cms::labels.website.enabled'))
                ->boolean(),
        ])
            ->filters([TernaryFilter::make('is_active')->label(__('cms::labels.website.enabled'))])
            ->recordActions([EditAction::make()])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBlockTypes::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
