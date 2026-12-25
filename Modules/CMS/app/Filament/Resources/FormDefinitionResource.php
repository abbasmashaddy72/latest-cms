<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\CMS\Enums\FormNotificationMethodEnum;
use Modules\CMS\Filament\Resources\FormDefinitionResource\Pages\CreateForm;
use Modules\CMS\Filament\Resources\FormDefinitionResource\Pages\EditForm;
use Modules\CMS\Filament\Resources\FormDefinitionResource\Pages\ListForms;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Services\FormSchema;
use Modules\Filament\Resources\AuthorizedResource;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;

class FormDefinitionResource extends AuthorizedResource
{
    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $model = FormDefinition::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.website.forms');
    }

    public static function getModelLabel(): string
    {
        return __('cms::navigations.website.form');
    }

    public static function getNavigationGroup(): string
    {
        return __('cms::navigations.groups.content_management');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('cms::navigations.website.form'))
                ->schema([
                    TextInput::make('name')
                        ->label(__('cms::labels.website.name'))
                        ->required()
                        ->maxLength(150),
                    TextInput::make('slug')
                        ->label(__('cms::labels.website.slug'))
                        ->required()
                        ->maxLength(150)
                        ->regex('/^[a-z0-9-]+$/D')
                        ->unique(ignoreRecord: true),
                    ToggleButtons::make('is_active')
                        ->boolean()
                        ->in([0, 1, false])
                        ->rule('boolean')
                        ->grouped()
                        ->required()
                        ->label(__('cms::labels.website.enabled'))
                        ->default(true),
                    ToggleButtons::make('captcha')
                        ->boolean()
                        ->in([0, 1, false])
                        ->rule('boolean')
                        ->grouped()
                        ->required()
                        ->label(__('cms::labels.website.captcha'))
                        ->helperText(__('cms::messages.website.captcha_help'))
                        ->default(true),
                    Textarea::make('success_message')
                        ->label(__('cms::labels.website.success_message'))
                        ->maxLength(2000)
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Section::make(__('cms::labels.website.fields'))
                ->schema([
                    Repeater::make('fields')
                        ->label(__('cms::labels.website.fields'))
                        ->schema([
                            TextInput::make('name')
                                ->label(__('cms::labels.website.field_key'))
                                ->required()
                                ->regex('/^[a-z][a-z0-9_]{0,49}$/D')
                                ->distinct(),
                            TextInput::make('label')
                                ->label(__('cms::labels.website.label'))
                                ->required()
                                ->maxLength(150),
                            Select::make('type')
                                ->label(__('cms::labels.website.type'))
                                ->options(array_combine(FormSchema::TYPES, array_map(fn ($key) => __('cms::enum_labels.form_field_type.' . $key), FormSchema::TYPES)))
                                ->required()
                                ->default('text')
                                ->live(),
                            ToggleButtons::make('required')
                                ->boolean()
                                ->in([0, 1, false])
                                ->rule('boolean')
                                ->grouped()
                                ->required()
                                ->label(__('cms::labels.website.required'))
                                ->default(false),
                            TextInput::make('max_length')
                                ->label(__('cms::labels.website.max_length'))
                                ->numeric()
                                ->integer()
                                ->minValue(1)
                                ->maxValue(5000)
                                ->default(2000),
                            TextInput::make('min')
                                ->label(__('cms::labels.website.minimum'))
                                ->numeric()
                                ->minValue(-1000000)
                                ->maxValue(1000000)
                                ->visible(fn (Get $get) => $get('type') === 'number'),
                            TextInput::make('max')
                                ->label(__('cms::labels.website.maximum'))
                                ->numeric()
                                ->minValue(-1000000)
                                ->maxValue(1000000)
                                ->visible(fn (Get $get) => $get('type') === 'number'),
                            Repeater::make('options')
                                ->label(__('cms::labels.website.options'))
                                ->simple(TextInput::make('value')
                                    ->label(__('cms::labels.website.value'))
                                    ->required()
                                    ->maxLength(150))
                                ->maxItems(50)
                                ->visible(fn (Get $get) => $get('type') === 'select')
                                ->columnSpanFull(),
                        ])
                        ->minItems(1)
                        ->maxItems(30)
                        ->cloneable()
                        ->collapsible()
                        ->columns(2)
                        ->itemLabel(fn ($state) => $state['label'] ?? __('cms::labels.website.field'))
                        ->columnSpanFull(),
                ]),
            Section::make(__('cms::labels.website.notifications'))
                ->schema([
                    Select::make('notification_method')
                        ->label(__('cms::labels.website.notification_method'))
                        ->options(FormNotificationMethodEnum::options())
                        ->default(FormNotificationMethodEnum::Database->value)
                        ->required(),
                    TextInput::make('recipient_email')
                        ->label(__('cms::labels.website.recipient_email'))
                        ->email()
                        ->maxLength(254),
                    Select::make('recipient_ids')
                        ->label(__('cms::labels.website.recipients'))
                        ->multiple()
                        ->options(function () {
                            $class = tenancy()->initialized ? TenantUser::class : CentralUser::class;

                            return $class::query()
                                ->limit(500)
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->maxItems(20),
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
            TextColumn::make('slug')
                ->label(__('cms::labels.website.slug'))
                ->searchable(),
            IconColumn::make('is_active')
                ->label(__('cms::labels.website.enabled'))
                ->boolean(),
        ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListForms::route('/'),
            'create' => CreateForm::route('/create'),
            'edit' => EditForm::route('/{record}/edit'),
        ];
    }
}
