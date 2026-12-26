<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Components\Forms;

use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Modules\CMS\Enums\FontEnum;
use Modules\CMS\Enums\FooterTypeEnum;
use Modules\CMS\Enums\HeaderTypeEnum;
use Modules\CMS\Filament\Forms\Components\DraftUpload;
use Modules\CMS\Filament\Forms\Components\RangeSlider;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Support\BackgroundPresets;
use Modules\CMS\Support\ThemePresets;
use Modules\CMS\Support\VisualControls;
use Modules\Filament\Forms\Components\OpenStreetMapPicker;

class WebsiteSettingsForm
{
    public static function groups(): array
    {
        return [
            'website' => ['title', 'description', 'logo_url', 'dark_logo_url', 'logo_sizing', 'logo_height', 'logo_width', 'favicon_url'],
            'contact' => [
                'contact_email',
                'contact_phone',
                'contact_address',
                'contact_url',
                'social_links',
                'social_url',
                'map_provider',
                'location',
                'map_zoom',
                'map_height',
            ],
            'theme' => [
                'theme_preset',
                'surface',
                'mode',
                'background_type',
                'background_preset',
                'background_image',
                'background_blur',
                'primary_color',
                'accent_color',
                'enhanced_glass',
                'glass_opacity',
                'glass_blur',
                'surface_elevation',
                'high_contrast_text',
                'corner_radius',
                'section_spacing',
                'content_width',
                'border_width',
                'animation_style',
                'animation_duration',
            ],
            'typography' => ['body_font', 'heading_font', 'body_weight', 'heading_weight', 'body_size', 'heading_size', 'line_height'],
            'header' => ['header_type', 'show_header', 'sticky_header', 'header_buttons'],
            'footer' => ['footer_type', 'show_footer', 'footer_message'],
            'navigation' => ['mobile_navigation', 'mobile_items', 'mobile_labels', 'pagination_mode'],
            'seo' => ['indexable', 'seo_keywords'],
        ];
    }

    /** One persisted Theme group, with focused sub-tabs for easier editing. */
    public static function themeSchema(): array
    {
        $fields = [];

        foreach (self::fields('theme') as $field) {
            $fields[$field->getName()] = $field;
        }

        return [
            Tabs::make('theme_configuration')
                ->tabs([
                    Tab::make(__('cms::tabs.website.theme_gallery'))
                        ->icon('heroicon-o-swatch')
                        ->schema([$fields['theme_preset']]),
                    Tab::make(__('cms::tabs.website.background'))
                        ->icon('heroicon-o-photo')
                        ->schema([
                            Section::make(__('cms::labels.website.background_design'))
                                ->description(__('cms::labels.website.background_design_help'))
                                ->schema([
                                    $fields['background_type'],
                                    $fields['background_preset'],
                                    $fields['background_image'],
                                    $fields['background_blur'],
                                ])
                                ->columns(1),
                        ]),
                    Tab::make(__('cms::tabs.website.style_mode'))
                        ->icon('heroicon-o-paint-brush')
                        ->schema([
                            Section::make(__('cms::labels.website.appearance'))
                                ->schema([
                                    $fields['mode'],
                                    $fields['surface'],
                                    $fields['primary_color'],
                                    $fields['accent_color'],
                                ])
                                ->columns(2),
                            Section::make(__('cms::labels.website.readability'))
                                ->description(__('cms::labels.website.readability_help'))
                                ->schema([$fields['high_contrast_text']])
                                ->columns(1),
                        ]),
                    Tab::make(__('cms::tabs.website.layout_effects'))
                        ->icon('heroicon-o-adjustments-horizontal')
                        ->schema([
                            Section::make(__('cms::labels.website.glass_effects'))
                                ->description(__('cms::labels.website.glass_effects_help'))
                                ->schema([
                                    $fields['enhanced_glass'],
                                    $fields['glass_opacity'],
                                    $fields['glass_blur'],
                                    $fields['surface_elevation'],
                                ])
                                ->visible(fn (Get $get): bool => $get('surface') === 'glass')
                                ->columns(2),
                            Section::make(__('cms::labels.website.layout_dimensions'))
                                ->schema([
                                    $fields['corner_radius'],
                                    $fields['section_spacing'],
                                    $fields['content_width'],
                                    $fields['border_width'],
                                ])
                                ->columns(2),
                            Section::make(__('cms::labels.website.animation'))
                                ->schema([
                                    $fields['animation_style'],
                                    $fields['animation_duration'],
                                ])
                                ->columns(2),
                        ]),
                ])->columnSpanFull(),
        ];
    }

    public static function fields(string $group): array
    {
        $fields = [];

        foreach (self::groups()[$group] as $key) {
            if (isset(VisualControls::RANGES[$key])) {
                $slider = RangeSlider::make($key)->range($key);

                if ($key === 'background_blur') {
                    $slider->required()
                        ->visible(fn (Get $get): bool => $get('background_type') === 'image');
                }

                $fields[] = $slider;

                continue;
            }
            $field = match ($key) {
                'reusable_header_id', 'reusable_footer_id' => Select::make($key)
                    ->options(fn () => ReusableSection::published()->pluck('title', 'id')->all())
                    ->nullable()
                    ->placeholder(__('None (Default)')),
                'location' => OpenStreetMapPicker::make($key)->height(380),
                'background_type' => Select::make($key)
                    ->options([
                        'none' => __('cms::labels.website.none'),
                        'gradient' => __('cms::labels.website.gradient'),
                        'abstract' => __('cms::labels.website.abstract'),
                        'image' => __('cms::labels.website.image'),
                    ])->live()
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        if (! in_array($state, ['gradient', 'abstract'], true)) {
                            return;
                        }
                        $preset = BackgroundPresets::STYLES[$get('background_preset') ?? ''] ?? null;

                        if ($preset === null || $preset['type'] !== $state) {
                            $set('background_preset', $state === 'gradient' ? 'aurora' : 'electric');
                        }
                    }),
                'background_preset' => ViewField::make($key)
                    ->view('cms::filament.forms.background-gallery')
                    ->viewData(['backgrounds' => BackgroundPresets::STYLES])
                    ->columnSpanFull()
                    ->visible(fn (Get $get): bool => in_array($get('background_type'), ['gradient', 'abstract'], true)),
                'background_image' => DraftUpload::make($key)
                    ->image()
                    ->storeFiles(false)
                    ->maxSize(10240)
                    ->visible(fn (Get $get): bool => $get('background_type') === 'image'),
                'logo_url', 'dark_logo_url', 'favicon_url' => DraftUpload::make($key)
                    ->image()
                    ->storeFiles(false)
                    ->maxSize(10240),
                'logo_sizing' => ToggleButtons::make($key)
                    ->options([
                        'width_auto' => 'Height (Width Auto)',
                        'height_auto' => 'Width (Height Auto)',
                    ])
                    ->inline()
                    ->live()
                    ->default('width_auto'),
                'pagination_mode' => ToggleButtons::make($key)
                    ->options([
                        'infinite_scroll' => 'Auto load on scroll',
                        'buttons' => 'Previous & Next buttons',
                    ])
                    ->inline()
                    ->default('infinite_scroll'),
                'logo_height' => TextInput::make($key)
                    ->numeric()
                    ->minValue(16)
                    ->maxValue(200)
                    ->suffix('px')
                    ->visible(fn (Get $get): bool => ($get('logo_sizing') ?? 'width_auto') !== 'height_auto'),
                'logo_width' => TextInput::make($key)
                    ->numeric()
                    ->minValue(32)
                    ->maxValue(400)
                    ->suffix('px')
                    ->visible(fn (Get $get): bool => ($get('logo_sizing') ?? 'width_auto') === 'height_auto'),
                'map_provider' => ToggleButtons::make($key)
                    ->options([
                        'openstreetmap' => 'OpenStreetMap',
                        'google_maps' => 'Google Maps (Free)',
                        'none' => 'Hide Map',
                    ])
                    ->inline()
                    ->default('openstreetmap'),
                'theme_preset' => ViewField::make($key)
                    ->view('cms::filament.forms.theme-gallery')
                    ->viewData(['themes' => ThemePresets::gallery()])
                    ->columnSpanFull()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        foreach (ThemePresets::PRESETS[$state] ?? [] as $field => $value) {
                            $set($field, $value);
                        }
                    }),
                'surface' => ToggleButtons::make($key)
                    ->options([
                        'solid' => __('cms::labels.website.solid'),
                        'glass' => __('cms::labels.website.glass'),
                    ])->inline(),
                'mode' => ToggleButtons::make($key)
                    ->options([
                        'light' => __('cms::labels.website.light'),
                        'dark' => __('cms::labels.website.dark'),
                        'system' => __('cms::labels.website.system'),
                    ])->inline(),
                'primary_color', 'accent_color' => ColorPicker::make($key)->regex('/^#[0-9a-fA-F]{6}$/D'),
                'timezone' => Select::make($key)->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list())),
                'body_font', 'heading_font' => Select::make($key)->options(FontEnum::options()),
                'body_weight', 'heading_weight' => Select::make($key)
                    ->options(array_combine([300, 400, 500, 600, 700, 800], [300, 400, 500, 600, 700, 800])),
                'header_type' => ToggleButtons::make($key)
                    ->options(HeaderTypeEnum::class)
                    ->inline(),
                'footer_type' => ToggleButtons::make($key)
                    ->options(FooterTypeEnum::class)
                    ->inline(),
                'description', 'contact_address', 'footer_message' => Textarea::make($key)
                    ->maxLength(2000)
                    ->rows(3),
                'social_links' => Repeater::make($key)
                    ->schema([
                        TextInput::make('label')
                            ->label(__('cms::labels.website.label'))
                            ->required()
                            ->maxLength(80),
                        TextInput::make('url')
                            ->label(__('cms::labels.website.url'))
                            ->url()
                            ->required()
                            ->maxLength(2048),
                    ])
                    ->columns(2)
                    ->maxItems(10)
                    ->defaultItems(0),
                'header_buttons' => Repeater::make($key)
                    ->schema([
                        TextInput::make('label')
                            ->label(__('cms::labels.website.label'))
                            ->required()
                            ->maxLength(80),
                        TextInput::make('url')
                            ->label(__('cms::labels.website.url'))
                            ->required()
                            ->maxLength(2048),
                    ])
                    ->columns(2)
                    ->maxItems(4)
                    ->defaultItems(0),
                'contact_email' => TextInput::make($key)
                    ->email()
                    ->maxLength(254),
                'enabled', 'indexable', 'show_plans', 'show_header', 'show_footer', 'mobile_navigation', 'mobile_labels', 'sticky_header', 'enhanced_glass', 'high_contrast_text' => Toggle::make($key),
                default => TextInput::make($key)->maxLength(2048),
            };
            $fields[] = $field->label(__('cms::labels.website.' . $key))->live(debounce: 500);
        }

        return $fields;
    }
}
