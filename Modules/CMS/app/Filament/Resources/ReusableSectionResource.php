<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources;

use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;
use Modules\CMS\Enums\StatusEnum;
use Modules\CMS\Filament\Components\Forms\SectionBuilderForm;
use Modules\CMS\Filament\Resources\ReusableSectionResource\Pages\CreateReusableSection;
use Modules\CMS\Filament\Resources\ReusableSectionResource\Pages\EditReusableSection;
use Modules\CMS\Filament\Resources\ReusableSectionResource\Pages\ListReusableSections;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\Filament\Resources\AuthorizedResource;

class ReusableSectionResource extends AuthorizedResource
{
    use Translatable;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 19;

    protected static ?string $model = ReusableSection::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-square-3-stack-3d';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')
                ->label(__('cms::labels.title'))
                ->required()
                ->maxLength(150),
            TextInput::make('slug')
                ->label(__('cms::labels.slug'))
                ->required()
                ->maxLength(150)
                ->regex('/^[a-z0-9-]+$/D')
                ->unique(ignoreRecord: true),
            Select::make('slot')
                ->label(__('cms::labels.slot'))
                ->options([
                    'header' => __('cms::labels.reusable_section_header'),
                    'footer' => __('cms::labels.reusable_section_footer'),
                    'contact' => __('cms::labels.reusable_section_contact'),
                    'social' => __('cms::labels.reusable_section_social'),
                    'cta' => __('cms::labels.call_to_action'),
                    'content' => __('cms::labels.fieldsets.content.title'),
                ])->required()
                ->default('content'),
            Select::make('status')
                ->label(__('cms::labels.status'))
                ->options(StatusEnum::class)
                ->disabled()
                ->dehydrated(false)
                ->default('draft'),
            DateTimePicker::make('publish_at')
                ->label(__('cms::labels.publish_at'))
                ->timezone(fn (): string => app(WebsiteSettings::class)->timezone)
                ->seconds(false),
            DateTimePicker::make('unpublish_at')
                ->label(__('cms::labels.unpublish_at'))
                ->timezone(fn (): string => app(WebsiteSettings::class)->timezone)
                ->seconds(false)
                ->after('publish_at'),
            SectionBuilderForm::make()
                ->maxItems(5),
        ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')
                ->label(__('cms::labels.title'))
                ->searchable(),
            TextColumn::make('slot')->label(__('cms::labels.slot')),
            TextColumn::make('status')
                ->state(fn ($record): StatusEnum|string => StatusEnum::tryFrom(strtolower((string) $record->status)) ?? (string) $record->status)
                ->label(__('cms::labels.status'))
                ->badge(),
            TextColumn::make('publishing_error')
                ->toggleable(isToggledHiddenByDefault: true)
                ->label(__('cms::labels.publishing_error')),
        ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReusableSections::route('/'),
            'create' => CreateReusableSection::route('/create'),
            'edit' => EditReusableSection::route('/{record}/edit'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('cms::navigations.reusable_section_model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('cms::navigations.labels.reusable_sections');
    }

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.labels.reusable_sections');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('cms::navigations.groups.content_management');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
