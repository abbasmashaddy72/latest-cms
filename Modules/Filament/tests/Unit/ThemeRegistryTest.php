<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Unit;

use InvalidArgumentException;
use Modules\Filament\Themes\ThemeRegistry;
use PHPUnit\Framework\TestCase;

class ThemeRegistryTest extends TestCase
{
    public function test_curated_presets_are_safe_and_previewable(): void
    {
        $registry = new ThemeRegistry;
        self::assertCount(19, $registry->all());

        self::assertSame('#9580ff', $registry->get('dracula')['primary']);
        self::assertSame('dark', $registry->get('dracula')['mode']);
        self::assertArrayHasKey('nord', $registry->all());
        self::assertArrayHasKey('sunset', $registry->all());

        foreach ($registry->all() as $theme) {
            self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/iD', $theme['primary']);
            self::assertContains($theme['mode'], [
                'light',
                'dark',
                'system',
            ]);
        }
    }

    public function test_unknown_themes_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ThemeRegistry)->get('arbitrary');
    }

    public function test_css_injection_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ThemeRegistry)
            ->register('bad', [
                'primary' => 'red; background:url(x)',
                'mode' => 'light',
            ]);
    }

    public function test_appearances_load_one_theme_between_shared_base_and_compact_styles(): void
    {
        $registry = new ThemeRegistry;
        self::assertSame(['platform-default', 'aberdeen', 'liquid-glass', 'noreviq', 'sleek', 'press-vellum'], array_keys($registry->appearances()));

        foreach ($registry->appearances() as $key => $appearance) {
            $assets = $registry->assets($key);
            self::assertSame('Modules/Filament/resources/css/theme.css', $assets[0]);
            self::assertContains($appearance['asset'], $assets);
            self::assertSame('Modules/Filament/resources/css/compact.css', $assets[array_key_last($assets)]);
            self::assertCount($key === 'platform-default' ? 2 : 3, array_unique($assets));
            self::assertSame($appearance['label'], $registry->appearanceOptions()[$key]);
            self::assertContains($appearance['mode'], ['system', 'light', 'dark']);

            foreach ($assets as $asset) {
                self::assertFileExists(dirname(__DIR__, 4) . '/' . $asset);
            }
        }
    }

    public function test_retired_appearance_preferences_resolve_without_becoming_selectable_again(): void
    {
        $registry = new ThemeRegistry;
        self::assertSame('platform-default', $registry->resolveAppearance('eclipse'));
        self::assertSame('platform-default', $registry->resolveAppearance('kinetics'));
        self::assertSame('press-vellum', $registry->resolveAppearance('vellum'));
        self::assertSame('press-vellum', $registry->resolveAppearance('qt5'));
        self::assertSame('liquid-glass', $registry->resolveAppearance('glass'));
        self::assertSame('platform-default', $registry->resolveAppearance('../../outside.css'));
        self::assertSame('platform-default', $registry->resolveAppearance(null));
        self::assertArrayNotHasKey('kinetics', $registry->appearances());
        self::assertArrayNotHasKey('eclipse', $registry->appearances());
        self::assertArrayNotHasKey('vellum', $registry->appearances());
    }
}
