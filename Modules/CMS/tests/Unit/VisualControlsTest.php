<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Unit;

use Illuminate\Validation\ValidationException;
use Modules\CMS\Support\VisualControls;
use Tests\TestCase;

class VisualControlsTest extends TestCase
{
    public function test_every_slider_default_is_valid_and_public_values_clamp_to_its_bounds(): void
    {
        foreach (VisualControls::RANGES as $key => [$min, $max, $default, $step]) {
            VisualControls::validate([$key => $default]);
            self::assertGreaterThan(0, $step);
            self::assertSame((float) $max, (float) VisualControls::value($key, 10000000));
            self::assertSame((float) $min, (float) VisualControls::value($key, -10000000));
        }
    }

    public function test_off_step_values_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        VisualControls::validate(['section_spacing' => 17]);
    }
}
