<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Components\Forms;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;
use Modules\CMS\Enums\StatusEnum;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Settings\WebsiteSettings;

class PageConfigurationForm
{
    public static function make(?string $type = null, ?string $baseURL = '/'): Group
    {
        return Group::make()
            ->schema([
                Fieldset::make('general_information')
                    ->label(__('cms::labels.fieldsets.general.information.title'))
                    ->schema([
                        TextInput::make('title')
                            ->label(__('cms::labels.title'))
                            ->lazy()
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $operation, ?string $old, ?string $state, Page|Post|Category|ReusableSection|null $record) {
                                if ($operation === 'edit' && in_array($record->status, ['published', 'Published'], true)) {
                                    return;
                                }

                                if (($get('slug') ?? '') !== Str::slug($old)) {
                                    return;
                                }
                                $set('slug', Str::slug($state));
                            })
                            ->columnSpan(1),
                        TextInput::make('slug')
                            ->label(__('cms::labels.slug'))
                            ->required(fn (Get $get): bool => ! ($type === 'is_front_page' && (bool) $get('is_front_page')))
                            ->nullable()
                            ->dehydrateStateUsing(fn (?string $state, Get $get): string => filled($state) ? $state : (($type === 'is_front_page' && (bool) $get('is_front_page')) ? 'home' : (string) $state))
                            ->maxLength(255)
                            ->regex('/^(?!(?:central|tenant|cms|insure360|portal|login|api|livewire|storage)$)[a-zA-Z0-9-]+$/D')
                            ->unique(ignoreRecord: true)
                            ->disabled(fn (?string $operation, Page|Post|Category|ReusableSection|null $record) => $operation === 'edit' && in_array($record->status, ['published', 'Published'], true)),
                    ])
                    ->columnSpan([
                        'default' => 1,
                        '2xl' => 3,
                    ])
                    ->columns([
                        'default' => 1,
                        'lg' => 2,
                    ]),
                Fieldset::make('page_settings')
                    ->label(__('cms::labels.fieldsets.page_settings.title'))
                    ->schema([
                        Toggle::make($type)
                            ->label(match ($type) {
                                'is_front_page' => __('cms::labels.is_front_page'),
                                'is_page' => __('cms::labels.is_page'),
                                default => __('cms::labels.page_settings'),
                            })
                            ->hidden(fn (): bool => $type === 'none')
                            ->lazy()
                            ->required(),
                        Toggle::make('has_comments')
                            ->label(__('cms::labels.has_comments'))
                            ->required(),
                        Toggle::make('has_reels')
                            ->label('Has Blogs / Mobile Shorts View')
                            ->helperText('On mobile, display posts in a vertical swipe feed like Instagram / YouTube Shorts.')
                            ->visible(fn (): bool => $type === 'is_front_page'),
                        DateTimePicker::make('publish_at')
                            ->label(__('cms::labels.publish_at'))
                            ->timezone(fn (): string => app(WebsiteSettings::class)->timezone)
                            ->displayFormat(\Modules\Base\Support\LocalizedDateTimeFormats::dateTime())
                            ->native(false)
                            ->helperText(fn (): string => __('cms::messages.dates_shown_in', ['value_1' => app(WebsiteSettings::class)->timezone]))
                            ->seconds(false),
                        DateTimePicker::make('unpublish_at')
                            ->label(__('cms::labels.unpublish_at'))
                            ->timezone(fn (): string => app(WebsiteSettings::class)->timezone)
                            ->displayFormat(\Modules\Base\Support\LocalizedDateTimeFormats::dateTime())
                            ->native(false)
                            ->helperText(fn (): string => __('cms::messages.dates_shown_in', ['value_1' => app(WebsiteSettings::class)->timezone]))
                            ->seconds(false)
                            ->after('publish_at'),
                        Select::make('status')
                            ->label(__('cms::labels.status'))
                            ->default('draft')
                            ->options(StatusEnum::class)
                            ->disabled()
                            ->dehydrated(false),
                    ])
                    ->columnSpan(1)
                    ->columns(1),
            ])
            ->columns([
                'default' => 1,
                'md' => 2,
                '2xl' => 4,
            ])->columnSpanFull();
    }
}
