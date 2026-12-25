<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Unit;

use ErrorException;
use Modules\CMS\Filament\Components\Forms\WebsiteSettingsForm;
use Modules\CMS\Support\BackgroundPresets;
use Modules\CMS\Support\ThemePresets;
use Modules\CMS\Support\VisualControls;
use Tests\TestCase;

class ThemeGalleryAndPreviewTest extends TestCase
{
    public function test_webflow_catalogue_contains_exactly_thirty_presets_and_preserves_the_original_twelve(): void
    {
        self::assertCount(30, ThemePresets::WEBFLOW_PALETTES);
        self::assertCount(42, ThemePresets::PRESETS);

        foreach (ThemePresets::WEBFLOW_PALETTES as $key => $palette) {
            self::assertArrayHasKey($key, ThemePresets::PRESETS);
            self::assertSame('wf_', substr($key, 0, 3));
            self::assertGreaterThanOrEqual(2, count($palette['colors']));
            self::assertLessThanOrEqual(5, count($palette['colors']));
            self::assertContains($palette['source'], ['exact', 'inspired']);
            self::assertNotSame('cms::labels.website.' . $key, __('cms::labels.website.' . $key));

            foreach ($palette['colors'] as $color) {
                self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $color);
            }
        }
        self::assertSame(range(1, 30), array_column(array_values(ThemePresets::WEBFLOW_PALETTES), 'number'));
        self::assertSame(7, count(array_filter(ThemePresets::WEBFLOW_PALETTES, static fn (array $palette): bool => $palette['source'] === 'inspired')));
        self::assertArrayHasKey('assurance', ThemePresets::PRESETS);
        self::assertArrayHasKey('nordic', ThemePresets::PRESETS);
    }

    public function test_gallery_exposes_all_palette_swatch_colors_without_persisting_metadata_as_settings(): void
    {
        $gallery = ThemePresets::gallery();
        self::assertCount(42, $gallery);
        self::assertSame(5, count($gallery['wf_pink_purple_gold']['palette']));
        self::assertSame('webflow', $gallery['wf_navy_scarlet']['group']);
        self::assertSame('original', $gallery['assurance']['group']);
        self::assertArrayNotHasKey('palette', ThemePresets::PRESETS['wf_navy_scarlet']);
    }

    public function test_every_theme_references_an_available_light_and_dark_background(): void
    {
        foreach (ThemePresets::PRESETS as $key => $theme) {
            self::assertArrayHasKey($theme['background_preset'], BackgroundPresets::STYLES, $key);
            self::assertContains($theme['mode'], ['light', 'dark', 'system']);
            self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $theme['primary_color']);
            $background = BackgroundPresets::style($theme['background_preset']);
            self::assertNotEmpty($background['light']);
            self::assertNotEmpty($background['dark']);
        }
    }

    public function test_every_background_separates_a_css_image_from_its_color_and_has_light_dark_variants(): void
    {
        foreach (BackgroundPresets::STYLES as $name => $preset) {
            self::assertContains($preset['type'], ['gradient', 'abstract'], $name);

            foreach (['light', 'dark'] as $mode) {
                self::assertStringContainsString('gradient(', $preset[$mode], $name);
                self::assertDoesNotMatchRegularExpression('/,\s*#[0-9a-f]{6}\s*$/i', $preset[$mode], $name);
                self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $preset[$mode . '_color'], $name);
            }
        }
    }

    public function test_unset_background_uses_the_default_without_a_php_deprecation(): void
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }, E_DEPRECATED);

        try {
            self::assertSame(BackgroundPresets::STYLES['aurora'], BackgroundPresets::style(null));
        } finally {
            restore_error_handler();
        }
    }

    public function test_image_background_has_mandatory_nonzero_blur_and_theme_editor_sections(): void
    {
        $themeGroup = WebsiteSettingsForm::groups()['theme'];
        self::assertContains('background_blur', $themeGroup);
        self::assertContains('enhanced_glass', $themeGroup);
        self::assertContains('surface_elevation', $themeGroup);
        self::assertContains('high_contrast_text', $themeGroup);
        self::assertSame([4, 40, 16, 2, 'px'], VisualControls::RANGES['background_blur']);
        self::assertSame([0, 40, 20, 2, 'px'], VisualControls::RANGES['surface_elevation']);
        self::assertSame(16.0, VisualControls::value('background_blur', null));
        self::assertSame(20.0, VisualControls::value('surface_elevation', null));
        self::assertSame(4, VisualControls::value('background_blur', -100));
        self::assertSame(40, VisualControls::value('background_blur', 500));
        self::assertCount(1, WebsiteSettingsForm::themeSchema());
    }

    public function test_preview_defaults_incomplete_slider_fields_without_modifying_save_validation(): void
    {
        $values = VisualControls::forPreview([
            'padding' => null,
            'gap' => '',
            'corner_radius' => 'bad-value',
        ]);
        self::assertEquals(VisualControls::RANGES['padding'][2], $values['padding']);
        self::assertEquals(VisualControls::RANGES['gap'][2], $values['gap']);
        self::assertEquals(VisualControls::RANGES['corner_radius'][2], $values['corner_radius']);
        VisualControls::validate($values);
    }
}
