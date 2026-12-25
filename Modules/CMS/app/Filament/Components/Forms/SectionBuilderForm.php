<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Components\Forms;

use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\CMS\Enums\AspectRatioEnum;
use Modules\CMS\Enums\BackgroundAbstractEnum;
use Modules\CMS\Enums\BackgroundTypeEnum;
use Modules\CMS\Enums\CombinationTypeEnum;
use Modules\CMS\Enums\TextAlignmentTypeEnum;
use Modules\CMS\Filament\Forms\Components\DraftUpload;
use Modules\CMS\Filament\Forms\Components\RangeSlider;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Services\BlockCatalog;
use Modules\CMS\Services\ContentDrafts;
use Modules\CMS\Services\DataSources;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Services\WebsiteSeo;

use function Illuminate\Support\enum_value;

class SectionBuilderForm
{
    public static function make(): Repeater
    {
        return Repeater::make('sections')
            ->label(__('cms::labels.website.sections'))
            ->schema([
                Hidden::make('id'),
                Section::make(__('cms::labels.section_details_label'))
                    ->schema([
                        Toggle::make('is_active')
                            ->label(__('cms::labels.website.enabled'))
                            ->default(true),
                        TextInput::make('title')
                            ->label(__('cms::labels.website.title'))
                            ->maxLength(150)
                            ->live(onBlur: true),
                        Textarea::make('message')
                            ->label(__('cms::labels.website.description'))
                            ->maxLength(2000),
                        Select::make('reusable_section_id')
                            ->label(__('cms::labels.website.reusable_section'))
                            ->options(fn () => ReusableSection::published()->pluck('title', 'id')->all()),
                    ])
                    ->columns(2)
                    ->collapsible(),
                Tabs::make('section_tabs')
                    ->tabs([
                        Tab::make(__('cms::tabs.website.layout'))
                            ->schema([
                                Select::make('combination_type')
                                    ->label(__('cms::labels.website.layout'))
                                    ->options(CombinationTypeEnum::class)
                                    ->default('1by1'),
                                Select::make('background_type')
                                    ->label(__('cms::labels.website.background'))
                                    ->options(BackgroundTypeEnum::class)
                                    ->default('none')
                                    ->live(),
                                ColorPicker::make('background_color')
                                    ->label(__('cms::labels.website.background_color'))
                                    ->visible(fn (Get $get) => enum_value($get('background_type')) === 'color'),
                                Select::make('background_abstract')
                                    ->label(__('cms::labels.website.background'))
                                    ->options(BackgroundAbstractEnum::class)
                                    ->visible(fn (Get $get) => enum_value($get('background_type')) === 'abstract'),
                                DraftUpload::make('appearance.background_image')
                                    ->label(__('cms::labels.website.background_image'))
                                    ->image()
                                    ->storeFiles(false)
                                    ->maxSize(10240)
                                    ->visible(fn (Get $get) => enum_value($get('background_type')) === 'image'),
                                RangeSlider::make('appearance.padding')->range('padding'),
                                RangeSlider::make('appearance.gap')->range('gap'),
                                RangeSlider::make('appearance.corner_radius')->range('corner_radius'),
                                Select::make('appearance.visibility')
                                    ->label(__('cms::labels.website.visibility'))
                                    ->options([
                                        'all' => __('cms::labels.website.all_devices'),
                                        'desktop' => __('cms::labels.website.desktop'),
                                        'mobile' => __('cms::labels.website.mobile'),
                                    ])
                                    ->default('all'),
                                Select::make('appearance.animation_style')
                                    ->label(__('cms::labels.website.section_animation'))
                                    ->options([
                                        'default' => __('cms::labels.website.inherit_global'),
                                        'none' => __('cms::labels.website.none'),
                                        'fade' => 'Fade in',
                                        'fade_up' => 'Fade & Slide Up',
                                        'zoom' => 'Subtle Scale',
                                        'blur_reveal' => 'iOS Blur Reveal',
                                        'slide_left' => __('cms::labels.website.slide_left'),
                                        'slide_right' => __('cms::labels.website.slide_right'),
                                    ])
                                    ->default('default'),
                                RangeSlider::make('appearance.animation_duration')
                                    ->label(__('cms::labels.website.animation_duration'))
                                    ->range('animation_duration'),
                            ])
                            ->columns([
                                'default' => 1,
                                'md' => 2,
                                'xl' => 3,
                            ]),
                        Tab::make(__('cms::tabs.website.blocks'))
                            ->schema([
                                Repeater::make('blocks')
                                    ->label(__('cms::labels.website.blocks'))
                                    ->schema(self::blockFields())
                                    ->cloneable()
                                    ->collapsible()
                                    ->reorderable()
                                    ->reorderableWithButtons()
                                    ->maxItems(20)
                                    ->defaultItems(0)
                                    ->itemLabel(function (array $state): string {
                                        $id = $state['block_type_id'] ?? null;

                                        return (is_int($id) || is_string($id) ? BlockType::find($id)?->getAttribute('name') : null) ?? __('cms::labels.website.block');
                                    })
                                    ->addActionLabel(__('cms::actions.website.add_block'))
                                    ->columns(2),
                            ]),
                    ])->columnSpanFull(),
            ])->cloneable()
            ->cloneAction(fn (Action $action) => $action->action(function (array $arguments, Repeater $component): void {
                $items = $component->getState();
                $copy = $items[$arguments['item']];
                unset($copy['id']);
                $items[(string) Str::uuid()] = $copy;
                $component->state($items);
                $component->callAfterStateUpdated();
            }))
            ->collapsible()
            ->reorderable()
            ->reorderableWithButtons()
            ->maxItems(20)
            ->defaultItems(0)
            ->itemLabel(fn (array $state) => (is_string($state['title'] ?? null) ? $state['title'] : null) ?: __('cms::labels.website.section'))
            ->addActionLabel(__('cms::actions.website.add_section'))
            ->columns(2)
            ->columnSpanFull();
    }

    public static function blockFields(): array
    {
        return [
            Hidden::make('schema_version')->default(1),
            Actions::make([
                Action::make('preview_block_modal')
                    ->label(__('cms::actions.website.preview_component'))
                    ->icon('heroicon-o-eye')
                    ->modalSubmitAction(false)
                    ->modalWidth('7xl')
                    ->modalContent(function (Get $get, $livewire) {
                        $state = $get('');

                        try {
                            $page = app(ContentDrafts::class)->preview($livewire->record ?? new Page, [
                                'title' => __('cms::actions.website.preview_component'),
                                'sections' => [[
                                    'background_type' => 'none',
                                    'combination_type' => '1by1',
                                    'is_active' => true,
                                    'blocks' => [$state],
                                ]],
                            ], app()->getLocale());
                            if (! $page instanceof Page && ! $page instanceof Post && ! $page instanceof Category && ! $page instanceof ReusableSection) {
                                throw new LogicException('Unsupported CMS preview content.');
                            }
                            $html = view('cms::app', [
                                'payload' => app(PublicWebsitePayload::class)->make($page, 'page', preview: true),
                                'seo' => app(WebsiteSeo::class)->prepare(null, $page),
                            ])->render();

                            return view('cms::filament.component-preview', ['html' => $html]);
                        } catch (ValidationException $exception) {
                            return view('cms::filament.component-preview-errors', ['errors' => $exception->errors()]);
                        }
                    }),
            ])->columnSpanFull(),
            Toggle::make('is_active')
                ->label(__('cms::labels.website.enabled'))
                ->default(true),
            Select::make('block_type_id')
                ->label(__('cms::labels.website.block_type'))
                ->options(fn () => app(BlockCatalog::class)->selectorOptions())
                ->allowHtml()
                ->required()
                ->live()
                ->helperText(fn (Get $get) => app(BlockCatalog::class)->forType($get('block_type_id'))['description'] ?? __('cms::labels.website.choose_block'))
                ->afterStateUpdated(function (Get $get, Set $set): void {
                    $sources = array_keys(app(BlockCatalog::class)->sourceOptions($get('block_type_id')));

                    if (! in_array($get('data_source'), $sources, true)) {
                        $set('data_source', $sources[0] ?? 'manual');
                    }
                })->columnSpanFull(),
            Tabs::make('block_tabs')
                ->tabs([
                    Tab::make(__('cms::tabs.content'))
                        ->icon('heroicon-o-document-text')
                        ->schema([
                            Select::make('icon')
                                ->label(__('cms::labels.website.icon'))
                                ->options(array_combine(BlockCatalog::ICONS, BlockCatalog::ICONS))
                                ->visible(fn (Get $get) => self::supports($get, 'icon'))
                                ->searchable(),
                            Select::make('data_source')
                                ->label(__('cms::labels.website.data_source'))
                                ->options(fn (Get $get) => app(BlockCatalog::class)->sourceOptions($get('block_type_id')))
                                ->default('manual')
                                ->visible(fn (Get $get) => self::supports($get, 'data_source'))
                                ->required()
                                ->live(),
                            Select::make('collection_ids')
                                ->label(__('cms::labels.website.selected_records'))
                                ->options(fn (Get $get) => Collection::query()
                                    ->where('is_active', true)
                                    ->where('block_type_id', $get('block_type_id'))
                                    ->limit(500)
                                    ->pluck('name', 'id')
                                    ->all())
                                ->getSearchResultsUsing(fn (Get $get, string $search) => Collection::query()
                                    ->where('is_active', true)
                                    ->where('block_type_id', $get('block_type_id'))
                                    ->where('name', 'like', '%' . $search . '%')
                                    ->limit(50)
                                    ->pluck('name', 'id')
                                    ->all())
                                ->getOptionLabelsUsing(fn (array $values) => Collection::query()
                                    ->whereKey($values)
                                    ->pluck('name', 'id')
                                    ->all())
                                ->multiple()
                                ->maxItems(50)
                                ->visible(fn (Get $get) => $get('data_source') === 'collection' && self::supports($get, 'data_source'))
                                ->columnSpanFull(),
                            Select::make('model_name')
                                ->label(__('cms::labels.website.model_data'))
                                ->options(fn () => app(DataSources::class)->options())
                                ->visible(fn (Get $get) => $get('data_source') === 'model' && self::supports($get, 'data_source'))
                                ->required(fn (Get $get) => $get('data_source') === 'model' && self::supports($get, 'data_source'))
                                ->live(),
                            Select::make('record_ids')
                                ->label(__('cms::labels.website.selected_records'))
                                ->multiple()
                                ->maxItems(50)
                                ->options(fn (Get $get) => app(DataSources::class)
                                    ->records((string) $get('model_name'), ['limit' => 50])
                                    ->mapWithKeys(fn ($record) => [$record->id => $record->title])
                                    ->all())
                                ->getSearchResultsUsing(fn (Get $get, string $search) => app(DataSources::class)->selectOptions((string) $get('model_name'), $search))
                                ->getOptionLabelsUsing(fn (Get $get, array $values) => app(DataSources::class)->selectOptions((string) $get('model_name'), ids: $values))
                                ->visible(fn (Get $get) => $get('data_source') === 'model' && self::supports($get, 'data_source')),
                            Select::make('category_id')
                                ->label(__('cms::labels.website.category'))
                                ->options(fn () => Category::published()->pluck('title', 'id')->all())
                                ->visible(fn (Get $get) => $get('data_source') === 'model' && $get('model_name') === 'posts'),
                            Select::make('sort')
                                ->label(__('cms::labels.website.sort'))
                                ->options([
                                    'id' => __('cms::labels.website.order'),
                                    'created_at' => __('cms::labels.website.created'),
                                    'updated_at' => __('cms::labels.website.updated'),
                                ])
                                ->default('id')
                                ->visible(fn (Get $get) => in_array($get('data_source'), ['model', 'collection_query'], true) && self::supports($get, 'data_source')),
                            Select::make('direction')
                                ->label(__('cms::labels.website.direction'))
                                ->options([
                                    'asc' => __('cms::labels.website.ascending'),
                                    'desc' => __('cms::labels.website.descending'),
                                ])
                                ->default('desc')
                                ->visible(fn (Get $get) => in_array($get('data_source'), ['model', 'collection_query'], true) && self::supports($get, 'data_source')),
                            RangeSlider::make('limit')
                                ->range('limit')
                                ->visible(fn (Get $get) => in_array($get('data_source'), ['model', 'collection_query'], true) && self::supports($get, 'data_source')),
                            Select::make('form_id')
                                ->label(__('cms::labels.form'))
                                ->options(fn () => FormDefinition::query()
                                    ->where('is_active', true)
                                    ->pluck('name', 'id')
                                    ->all())
                                ->visible(fn (Get $get) => (app(BlockCatalog::class)->forType($get('block_type_id'))['block_name'] ?? null) === 'form')
                                ->required(fn (Get $get) => (app(BlockCatalog::class)->forType($get('block_type_id'))['block_name'] ?? null) === 'form')
                                ->columnSpanFull(),
                            Repeater::make('items')
                                ->label(__('cms::labels.website.manual_content'))
                                ->schema([
                                    TextInput::make('title')
                                        ->visible(fn (Get $get) => self::supports($get, 'title', '../../'))
                                        ->label(__('cms::labels.website.title'))
                                        ->maxLength(150),
                                    RichEditor::make('description')
                                        ->visible(fn (Get $get) => self::supports($get, 'description', '../../'))
                                        ->label(__('cms::labels.website.description'))
                                        ->disableToolbarButtons(['attachFiles'])
                                        ->columnSpanFull(),
                                    Textarea::make('message')
                                        ->visible(fn (Get $get) => self::supports($get, 'message', '../../'))
                                        ->label(__('cms::labels.website.message'))
                                        ->maxLength(10000),
                                    TextInput::make('url')
                                        ->visible(fn (Get $get) => self::supports($get, 'url', '../../'))
                                        ->label(__('cms::labels.website.url'))
                                        ->maxLength(2048),
                                    TextInput::make('button_text')
                                        ->visible(fn (Get $get) => self::supports($get, 'button_text', '../../'))
                                        ->label(__('cms::labels.website.button_label'))
                                        ->maxLength(150),
                                    TextInput::make('numeric_data')
                                        ->visible(fn (Get $get) => self::supports($get, 'numeric_data', '../../'))
                                        ->label(__('cms::labels.website.value'))
                                        ->maxLength(100)
                                        ->helperText(__('cms::messages.website.block_value_help')),
                                    Select::make('icon')
                                        ->visible(fn (Get $get) => self::supports($get, 'icon', '../../'))
                                        ->label(__('cms::labels.website.icon'))
                                        ->options(array_combine(BlockCatalog::ICONS, BlockCatalog::ICONS)),
                                    DraftUpload::make('image')
                                        ->visible(fn (Get $get) => self::supports($get, 'image', '../../') && ! self::supports($get, 'multiple_images', '../../'))
                                        ->label(__('cms::labels.website.image'))
                                        ->image()
                                        ->storeFiles(false)
                                        ->maxSize(10240),
                                    DraftUpload::make('images')
                                        ->visible(fn (Get $get) => self::supports($get, 'multiple_images', '../../'))
                                        ->label(__('cms::labels.website.gallery'))
                                        ->image()
                                        ->multiple()
                                        ->maxFiles(10)
                                        ->storeFiles(false)
                                        ->maxSize(10240),
                                    DraftUpload::make('document')
                                        ->label(__('cms::labels.documents'))
                                        ->acceptedFileTypes(['application/pdf'])
                                        ->storeFiles(false)
                                        ->maxSize(10240)
                                        ->visible(fn (Get $get) => self::supports($get, 'download_button', '../../')),
                                ])
                                ->defaultItems(0)
                                ->maxItems(50)
                                ->cloneable()
                                ->collapsible()
                                ->columns(2)
                                ->columnSpanFull()
                                ->visible(fn (Get $get) => $get('data_source') === 'manual' && self::supports($get, 'data_source')),
                        ])
                        ->columns(2),
                    Tab::make(__('cms::tabs.website.appearance'))
                        ->icon('heroicon-o-adjustments-horizontal')
                        ->schema([
                            RangeSlider::make('items_per_row')
                                ->range('items_per_row')
                                ->visible(fn (Get $get) => self::supports($get, 'items_per_row')),
                            Select::make('alignment')
                                ->label(__('cms::labels.website.alignment'))
                                ->options(TextAlignmentTypeEnum::class)
                                ->default('left')
                                ->visible(fn (Get $get) => self::supports($get, 'text_alignment')),
                            Select::make('ratio')
                                ->label(__('cms::labels.website.ratio'))
                                ->options(AspectRatioEnum::class)
                                ->default('16/9')
                                ->visible(fn (Get $get) => self::supports($get, 'ratio')),
                            RangeSlider::make('appearance.padding')->range('padding'),
                            RangeSlider::make('appearance.gap')->range('gap'),
                            RangeSlider::make('appearance.corner_radius')->range('corner_radius'),
                            RangeSlider::make('appearance.opacity')->range('opacity'),
                            Toggle::make('has_slides')
                                ->label(__('cms::labels.website.carousel'))
                                ->visible(fn (Get $get) => self::supports($get, 'slides'))
                                ->default(false),
                        ])
                        ->columns(2),
                ])->columnSpanFull(),
        ];
    }

    private static function supports(Get $get, string $capability, string $prefix = ''): bool
    {
        return app(BlockCatalog::class)->supports($get($prefix . 'block_type_id'), 'has_' . $capability);
    }
}
