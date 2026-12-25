<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Illuminate\Validation\ValidationException;
use Modules\CMS\Enums\FontEnum;
use Modules\CMS\Enums\FooterTypeEnum;
use Modules\CMS\Enums\HeaderTypeEnum;
use Modules\CMS\Filament\Components\Forms\WebsiteSettingsForm;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;

class WebsiteConfigurationTest extends WebsiteTestCase
{
    public function test_tab_order_location_typography_and_theme_are_persisted_and_exposed(): void
    {
        self::assertSame(['website', 'contact', 'theme', 'typography', 'header', 'footer', 'navigation', 'seo', 'advanced'], array_keys(WebsiteSettingsForm::groups()));
        $values = [
            'title' => 'Example',
            'location' => [
                'latitude' => 17.385,
                'longitude' => 78.4867,
                'formatted_address' => 'Hyderabad',
            ],
            'heading_font' => FontEnum::Lora->value,
            'surface' => 'glass',
            'corner_radius' => 24,
        ];
        app(WebsiteSettings::class)->fill($values)->save();
        $settings = app(WebsiteSettings::class);
        self::assertSame(17.385, $settings->location['latitude']);
        $payload = app(PublicWebsitePayload::class)->make(new Page(['title' => 'Example']), 'page');
        self::assertSame('glass', $payload['site']['surface']);
        self::assertStringContainsString('fonts.bunny.net/css?', $payload['site']['fonts_url']);
        self::assertStringContainsString('lora:700', $payload['site']['fonts_url']);
        self::assertSame(['clean', 'colored'], array_column(HeaderTypeEnum::cases(), 'value'));
        self::assertNotContains('custom', array_column(FooterTypeEnum::cases(), 'value'));
    }

    public function test_global_background_settings_persist_and_expose_only_signed_media_urls(): void
    {
        app(WebsiteSettings::class)
            ->fill([
                'background_type' => 'gradient',
                'background_preset' => 'ocean',
                'surface' => 'glass',
            ])->save();

        $settings = app(WebsiteSettings::class);
        self::assertSame('gradient', $settings->background_type);
        self::assertSame('ocean', $settings->background_preset);
        $payload = app(PublicWebsitePayload::class)->make(new Page(['title' => 'Example']), 'page');
        self::assertSame('gradient', $payload['site']['settings']['background_type']);
        self::assertSame('ocean', $payload['site']['settings']['background_preset']);
        self::assertArrayNotHasKey('background_image', $payload['site']['settings']);
        self::assertNull($payload['site']['background_image_url']);
    }

    public function test_invalid_style_values_are_rejected_server_side(): void
    {
        $this->expectException(ValidationException::class);
        app(WebsiteSettings::class)->fill(['glass_blur' => 100000])->save();
    }

    public function test_invalid_coordinates_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(WebsiteSettings::class)->fill(['location' => ['latitude' => 900, 'longitude' => 78]])->save();
    }
}
