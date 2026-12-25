<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Unit;

use Modules\CMS\Filament\Forms\Components\RangeSlider;
use Modules\CMS\Rules\ValidSliderStep;
use Modules\CMS\Support\VisualControls;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;

class RangeSliderValidationTest extends WebsiteTestCase
{
    public function test_filament_slider_does_not_interpret_laravel_rule_callback_as_component_dependency(): void
    {
        $slider = RangeSlider::make('appearance.gap')->range('gap');
        self::assertCount(5, $slider->getRange());
        self::assertIsArray($slider->getValidationRules());
        self::assertTrue(collect(VisualControls::rules('gap'))->contains(fn ($rule): bool => $rule instanceof ValidSliderStep));
    }
}
