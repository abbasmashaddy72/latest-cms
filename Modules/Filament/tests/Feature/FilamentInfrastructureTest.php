<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use DateTimeImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentAsset;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Malzariey\FilamentDaterangepickerFilter\Fields\DateRangePicker;
use Modules\Base\Settings\SettingDefinition;
use Modules\Base\Settings\Settings;
use Modules\Comms\Settings\ManualCampaignSettings;
use Modules\Filament\Forms\Components\RichContent\LegacyContentPlugin;
use Modules\Filament\Pages\Theme;
use Modules\Filament\Settings\LookAndFeelSettings;
use Modules\Filament\Settings\SettingsFieldFactory;
use Modules\Filament\Settings\SettingsRegistry;
use Modules\Filament\Tables\FilterState;
use Modules\Filament\Tests\Fixtures\InfrastructureForm;
use Modules\Filament\Themes\ThemeRegistry;
use Modules\Tenant\Settings\ThemeSettings;
use ReflectionClass;
use Tests\TestCase;

class FilamentInfrastructureTest extends TestCase
{
    public function test_rich_editor_defaults_apply_globally_with_legacy_tools_and_existing_upload_limits(): void
    {
        $schema = Schema::make(new InfrastructureForm)->components([RichEditor::make('body')]);
        $editor = $schema->getComponents()[0];
        self::assertSame('16rem', $editor->getMinHeight());
        self::assertSame('public', $editor->getFileAttachmentsDiskName());
        self::assertSame('images', $editor->getFileAttachmentsDirectory());
        self::assertSame('public', $editor->getFileAttachmentsVisibility());
        self::assertSame(['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml', 'application/pdf'], $editor->getFileAttachmentsAcceptedFileTypes());
        self::assertSame(2042, $editor->getFileAttachmentsMaxSize());
        self::assertTrue($editor->hasFileAttachments());
        self::assertInstanceOf(LegacyContentPlugin::class, $editor->getPlugins()[0]);
        $buttons = array_merge(...$editor->getToolbarButtons());
        foreach (['h1', 'h6', 'bold', 'checkedList', 'attachFiles', 'legacyGridBuilder', 'oembed', 'source', 'undo', 'redo'] as $button) {
            self::assertContains($button, $buttons);
        }
        self::assertSame('max-w-full', $editor->getExtraAttributes()['class']);
    }

    public function test_rich_editor_field_overrides_and_intentionally_empty_toolbars_remain_effective(): void
    {
        $schema = Schema::make(new InfrastructureForm)
            ->components([
                RichEditor::make('private_body')
                    ->toolbarButtons([['bold', 'italic']])
                    ->minHeight('8rem')
                    ->fileAttachmentsDisk('local')
                    ->fileAttachmentsDirectory('private')
                    ->fileAttachmentsVisibility('private')
                    ->fileAttachmentsAcceptedFileTypes(['text/plain'])
                    ->fileAttachmentsMaxSize(1024)
                    ->fileAttachments(false),
                RichEditor::make('block_description')->disableToolbarButtons(['attachFiles']),
                RichEditor::make('no_toolbar')->toolbarButtons([]),
            ]);
        [$private, $description, $empty] = $schema->getComponents();
        self::assertSame([['bold', 'italic']], $private->getToolbarButtons());
        self::assertSame('8rem', $private->getMinHeight());
        self::assertSame('local', $private->getFileAttachmentsDiskName());
        self::assertSame('private', $private->getFileAttachmentsDirectory());
        self::assertSame('private', $private->getFileAttachmentsVisibility());
        self::assertSame(['text/plain'], $private->getFileAttachmentsAcceptedFileTypes());
        self::assertSame(1024, $private->getFileAttachmentsMaxSize());
        self::assertFalse($private->hasFileAttachments());
        self::assertNotContains('attachFiles', array_merge(...$description->getToolbarButtons()));
        self::assertSame([], $empty->getToolbarButtons());
    }

    public function test_shared_select_defaults_allow_explicit_field_overrides_and_keep_the_icon_exception(): void
    {
        $select = Select::make('country');
        self::assertFalse($select->isNative());
        self::assertTrue($select->isSearchable());
        $select->native()
            ->searchable(false)
            ->optionsLimit(100);
        self::assertTrue($select->isNative());
        self::assertFalse($select->isSearchable());
        self::assertSame(100, $select->getOptionsLimit());
        self::assertTrue(Select::make('icon')->isNative());
    }

    public function test_empty_table_values_have_a_labelled_placeholder_and_explicit_placeholders_are_preserved(): void
    {
        $column = TextColumn::make('notes')->label('Notes <private>');

        self::assertStringContainsString('class="sr-only">Notes &lt;private&gt;: </span>—', $column->getPlaceholder()->toHtml());
        self::assertNull($column->getState());
        self::assertSame('Never', TextColumn::make('last_login_at')
            ->placeholder('Never')
            ->getPlaceholder());
    }

    public function test_date_range_trigger_uses_the_field_label_when_no_placeholder_is_provided(): void
    {
        $component = Livewire::test(new class extends InfrastructureForm
        {
            public function form(Schema $schema): Schema
            {
                return $schema->statePath('data')
                    ->components([
                        DateRangePicker::make('reportDates')->label('Report dates'),
                        DateRangePicker::make('customDates')
                            ->label('Custom dates')
                            ->placeholder('Choose dates'),
                    ]);
            }
        });

        $component->assertSeeHtml('aria-label="Report dates"')->assertSeeHtml('aria-label="Choose dates"');
    }

    public function test_date_range_picker_owns_its_filter_dom_without_ignoring_reactive_form_fields(): void
    {
        $livewire = new InfrastructureForm;

        foreach (['tableFilters', 'tableDeferredFilters'] as $statePath) {
            $schema = Schema::make($livewire)
                ->statePath($statePath)
                ->components([DateRangePicker::make('created_at')]);
            self::assertTrue($schema->getComponents()[0]->getExtraAttributes()['wire:ignore']);
        }

        $form = Schema::make($livewire)
            ->statePath('data')
            ->components([DateRangePicker::make('dateRange')->required()]);
        self::assertArrayNotHasKey('wire:ignore', $form->getComponents()[0]->getExtraAttributes());
        self::assertTrue($form->getComponents()[0]->isRequired());
    }

    public function test_layout_containers_fill_the_parent_row_while_explicit_spans_and_fields_remain_independent(): void
    {
        foreach ([Section::class, Grid::class, Fieldset::class] as $class) {
            $layout = $class::make();
            self::assertSame('full', $layout->getColumnSpan('default'));
            $layout->columnSpan(['default' => 1, 'lg' => 2]);
            self::assertSame(1, $layout->getColumnSpan('default'));
            self::assertSame(2, $layout->getColumnSpan('lg'));
        }

        self::assertSame(1, TextInput::make('name')->getColumnSpan('default'));
        self::assertSame(1, TextEntry::make('name')->getColumnSpan('default'));
    }

    public function test_personal_and_platform_theme_fields_accept_the_same_catalogue_and_reject_unknown_assets(): void
    {
        view()->share('errors', new ViewErrorBag);
        $registry = app(ThemeRegistry::class);
        $page = app(Theme::class);
        $sections = $page->form(Schema::make($page))->getComponents();
        self::assertCount(2, $sections);
        self::assertSame('Color Palette', $sections[0]->getHeading());
        self::assertSame('Look & Feel', $sections[1]->getHeading());
        $personal = $sections[1]->getChildComponents()[0];
        $platform = Schema::make($page)
            ->statePath('data')
            ->components(app(SettingsFieldFactory::class)->fields(LookAndFeelSettings::class))
            ->getComponents()[0];

        self::assertSame('sleek', (new ReflectionClass(LookAndFeelSettings::class))->getDefaultProperties()['appearance']);
        self::assertSame('professional_blue', (new ReflectionClass(ThemeSettings::class))->getDefaultProperties()['theme_key']);

        foreach ([$personal, $platform] as $field) {
            self::assertInstanceOf(ViewField::class, $field);
            self::assertSame('filament-infrastructure::forms.components.appearance-picker', $field->getView());
            $html = $field->toHtml();
            self::assertStringNotContainsString('$isDisabled()', $html);
            self::assertStringContainsString('type="search"', $html);
            self::assertStringContainsString('fi-input-wrp', $html);
            self::assertStringContainsString('type="radio"', $html);
            self::assertStringNotContainsString('<select', $html);
            self::assertStringContainsString('No appearances match your search.', $html);

            foreach ($registry->appearanceOptions() as $label) {
                self::assertStringContainsString($label, $html);
            }
        }

        self::assertSame('Look & Feel', app(SettingsRegistry::class)->all()['look_and_feel']->label);
        self::assertSame($registry->appearanceOptions(), LookAndFeelSettings::definition('appearance')->options);

        foreach (array_keys($registry->appearances()) as $key) {
            self::assertTrue(Validator::make(['appearance' => $key], ['appearance' => $personal->getValidationRules()])->passes(), $key);
            self::assertTrue(Validator::make(['appearance' => $key], ['appearance' => $platform->getValidationRules()])->passes(), $key);
        }

        foreach ([$personal, $platform] as $field) {
            self::assertTrue(Validator::make(['appearance' => '../../outside.css'], ['appearance' => $field->getValidationRules()])->fails());
        }
    }

    public function test_typed_fields_and_custom_overrides(): void
    {
        $factory = app(SettingsFieldFactory::class);
        $fields = $factory->fields(UiSettingsFixture::class);
        self::assertInstanceOf(TextInput::class, $fields[0]);
        self::assertInstanceOf(Toggle::class, $fields[1]);
        self::assertInstanceOf(TextInput::class, $fields[2]);
        self::assertInstanceOf(ToggleButtons::class, $fields[3]);
        self::assertInstanceOf(DatePicker::class, $fields[4]);
        self::assertInstanceOf(DateTimePicker::class, $fields[5]);
        $factory->override(UiSettingsFixture::class, 'title', fn ($key) => Textarea::make($key));
        self::assertInstanceOf(Textarea::class, $factory->fields(UiSettingsFixture::class)[0]);
    }

    public function test_settings_registry_has_only_populated_tabs(): void
    {
        $sections = app(SettingsRegistry::class)->all();
        self::assertEqualsCanonicalizing([
            'general',
            'branding',
            'theme',
            'sms',
            'localization',
            'email',
            'website',
            'ai_provider',
            'crm_defaults',
            'manual_campaigns',
            'look_and_feel',
        ], array_keys($sections));
        self::assertSame(ManualCampaignSettings::class, $sections['manual_campaigns']->settingsClass);
        self::assertSame('comms', $sections['manual_campaigns']->module);
        self::assertSame(['update_campaign'], $sections['manual_campaigns']->editPermissions);
        self::assertArrayHasKey('website', $sections);
        self::assertFalse(($sections['website']->visible)(), 'Website settings must not appear outside the CMS panel.');

        foreach ($sections as $section) {
            self::assertNotEmpty($section->settingsClass::properties());
        }
    }

    public function test_empty_text_form_state_preserves_typed_strings_and_nullable_dates(): void
    {
        $state = app(SettingsFieldFactory::class)->normalizeState(UiSettingsFixture::class, [
            'title' => null,
            'day' => null,
        ], 'data.general');
        self::assertSame([
            'title' => '',
            'day' => null,
        ], $state);
        $this->expectException(ValidationException::class);
        app(SettingsFieldFactory::class)->normalizeState(UiSettingsFixture::class, ['timeout' => null], 'data.general');
    }

    public function test_leaflet_stylesheet_resolves_its_images_in_the_public_directory(): void
    {
        $stylesheet = FilamentAsset::getStyleHref('leaflet', 'filament-infrastructure');
        $path = parse_url($stylesheet, PHP_URL_PATH);
        self::assertIsString($path);
        $publicStylesheet = public_path(ltrim($path, '/'));

        self::assertFileExists($publicStylesheet);
        foreach (['marker-icon.png', 'marker-icon-2x.png', 'marker-shadow.png', 'layers.png', 'layers-2x.png'] as $image) {
            self::assertFileExists(dirname($publicStylesheet) . '/images/' . $image);
        }
    }

    public function test_generic_components_and_theme_previews_render(): void
    {
        $component = Livewire::test(InfrastructureForm::class)
            ->assertSchemaExists('form')
            ->assertFormFieldExists('location')
            ->assertFormFieldExists('picture')
            ->assertSchemaComponentVisible('theme')
            ->assertFormFieldEnabled('theme')
            ->assertSchemaStateSet(['theme' => 'professional_blue'])
            ->assertSee('Professional Blue')
            ->assertSee('Emerald')
            ->assertSee('Take photo');
        $html = $component->html();
        self::assertStringContainsString('location-hydrated', $html);
        self::assertStringNotContainsString('crm-meeting', $html);
        $directory = base_path('storage/framework/testing/browser-fixtures');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        file_put_contents($directory . '/infrastructure-form-' . bin2hex(random_bytes(8)) . '.html', $html);
    }

    public function test_saved_filter_state_preserves_ranges_boolean_values_and_nested_fields(): void
    {
        $filters = [
            'range' => [
                'from' => '2026-01-01',
                'to' => '2026-01-31',
            ],
            'active' => ['value' => false],
            'zero' => ['value' => 0],
            'empty' => ['value' => null],
            'nested' => [
                'options' => [
                    'one',
                    'two',
                ],
            ],
        ];
        self::assertSame(array_diff_key($filters, ['empty' => true]), FilterState::nonEmpty($filters));
    }

    public function test_location_map_escapes_popup_labels_and_compiles(): void
    {
        $html = Blade::render('<x-filament-infrastructure-location-map :locations="$points" />', [
            'points' => [
                [
                    'latitude' => 1,
                    'longitude' => 2,
                    'label' => '<script>alert(1)</script>',
                ],
            ],
        ]);
        self::assertStringContainsString('label.textContent', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
    }
}
enum UiModeFixture: string
{
    case Standard = 'standard';
    case Premium = 'premium';
}
class UiSettingsFixture extends Settings
{
    public string $title = 'Test';

    public bool $enabled = true;

    public int $timeout = 30;

    public UiModeFixture $mode = UiModeFixture::Standard;

    public ?DateTimeImmutable $day = null;

    public ?DateTimeImmutable $moment = null;

    public static function group(): string
    {
        return 'ui_test';
    }

    public static function definitions(): array
    {
        return [
            SettingDefinition::make('timeout')->min(5)->max(240)->suffix('minutes'),
            SettingDefinition::make('day')->type('date'),
            SettingDefinition::make('moment')->type('datetime'),
        ];
    }
}
