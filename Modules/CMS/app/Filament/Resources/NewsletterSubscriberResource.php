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
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\CMS\Filament\Resources\NewsletterSubscriberResource\Pages\ManageNewsletterSubscribers;
use Modules\CMS\Models\NewsletterSubscriber;
use Modules\Filament\Resources\AuthorizedResource;

class NewsletterSubscriberResource extends AuthorizedResource
{
    protected static ?string $recordTitleAttribute = 'email';

    protected static ?string $model = NewsletterSubscriber::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-newspaper-line';

    protected static ?int $navigationSort = 16;

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::count();
    }

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.labels.newsletter_subscriber');
    }

    public static function getModelLabel(): string
    {
        return __('cms::navigations.singular.newsletter_subscriber');
    }

    public static function getNavigationGroup(): string
    {
        return __('cms::navigations.groups.blog_management');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Fieldset::make('subscription_details')
                ->label(__('cms::labels.fieldsets.subscription_details.title'))
                ->schema([
                    Toggle::make('is_active')
                        ->label(__('cms::labels.is_active'))
                        ->columnSpanFull()
                        ->default(true)
                        ->required(),
                    TextInput::make('name')
                        ->label(__('cms::labels.name'))
                        ->default(null),
                    TextInput::make('email')
                        ->label(__('cms::labels.email'))
                        ->email()
                        ->unique(ignorable: fn ($record) => $record)
                        ->required(),
                    DateTimePicker::make('subscription_date')
                        ->label(__('cms::labels.subscription_date'))
                        ->required(),
                ])
                ->columns([
                    'default' => 1,
                    'lg' => 2,
                ]),
            Fieldset::make('unsubscription_details')
                ->label(__('cms::labels.fieldsets.unsubscription_details.title'))
                ->schema([
                    DateTimePicker::make('unsubscription_date')->label(__('cms::labels.unsubscription_date')),
                    Textarea::make('unsubscription_reason')
                        ->label(__('cms::labels.unsubscription_reason'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')
                ->label(__('cms::labels.name'))
                ->searchable(),
            TextColumn::make('email')
                ->label(__('cms::labels.email'))
                ->searchable(),
            IconColumn::make('is_active')
                ->label(__('cms::labels.is_active'))
                ->boolean(),
            TextColumn::make('subscription_date')
                ->label(__('cms::labels.subscription_date'))
                ->dateTime()
                ->sortable(),
            TextColumn::make('unsubscription_date')
                ->label(__('cms::labels.unsubscription_date'))
                ->dateTime()
                ->description(fn (Model $record): string => $record->unsubscription_reason ?? '')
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
        return ['index' => ManageNewsletterSubscribers::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
