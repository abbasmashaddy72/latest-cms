<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Unit;

use Filament\Panel;
use Modules\Filament\Support\MobileUi;
use Tests\TestCase;

class MobileUiTest extends TestCase
{
    public function test_mobile_defaults_follow_each_request_in_auto_mode(): void
    {
        config()->set('filament-infrastructure.mobile_ui.enabled', null);
        $panel = Panel::make()->id('insure360');

        request()->headers->set('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36');
        self::assertFalse(MobileUi::deviceDefaultsEnabled($panel));
        self::assertTrue(MobileUi::enabledFor($panel));

        request()->headers->set('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1');
        self::assertTrue(MobileUi::isMobile());
        self::assertTrue(MobileUi::deviceDefaultsEnabled($panel));

        request()->headers->remove('User-Agent');
        self::assertFalse(MobileUi::deviceDefaultsEnabled($panel));
    }

    public function test_global_setting_applies_to_all_panels_and_can_be_restricted(): void
    {
        $central = Panel::make()->id('central');
        $main = Panel::make()->id('insure360');

        config()->set('filament-infrastructure.mobile_ui.enabled', true);
        config()->set('filament-infrastructure.mobile_ui.panels', []);
        self::assertTrue(MobileUi::enabledFor($central));
        self::assertTrue(MobileUi::enabledFor($main));

        config()->set('filament-infrastructure.mobile_ui.panels', ['insure360']);
        self::assertFalse(MobileUi::enabledFor($central));
        self::assertTrue(MobileUi::enabledFor($main));

        config()->set('filament-infrastructure.mobile_ui.enabled', false);
        self::assertFalse(MobileUi::enabledFor($main));
    }

    public function test_quick_create_and_additional_items_respect_panel_configuration(): void
    {
        $main = Panel::make()->id('insure360');
        $other = Panel::make()->id('central');
        config()->set('filament-infrastructure.mobile_ui.enabled', true);
        config()->set('filament-infrastructure.mobile_ui.panels', []);
        config()->set('filament-infrastructure.mobile_ui.quick_create_panels', ['insure360']);
        config()->set('filament-infrastructure.mobile_ui.items', [
            '*' => [['label' => 'Help', 'url' => '/help']],
            'insure360' => [[
                'label' => 'Reports',
                'url' => '/insure360/reports',
                'position' => 'after',
            ]],
        ]);

        self::assertTrue(MobileUi::hasQuickCreate($main));
        self::assertFalse(MobileUi::hasQuickCreate($other));
        self::assertCount(1, MobileUi::additionalItems($main));
        self::assertCount(1, MobileUi::additionalItems($main, 'after'));
        self::assertCount(1, MobileUi::additionalItems($other));
    }
}
