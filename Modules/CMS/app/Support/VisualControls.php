<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

use Illuminate\Support\Facades\Validator;
use Modules\CMS\Rules\ValidSliderStep;

final class VisualControls
{
    /** Single source for admin sliders, storage validation and public clamping: min, max, default, step, unit. */
    public const RANGES = [
        'glass_opacity' => [0.55, 1, 0.90, 0.01, '%'],
        'glass_blur' => [0, 32, 12, 1, 'px'],
        'background_blur' => [4, 40, 16, 2, 'px'],
        'corner_radius' => [0, 40, 16, 1, 'px'],
        'section_spacing' => [16, 128, 72, 4, 'px'],
        'content_width' => [768, 1536, 1280, 32, 'px'],
        'body_size' => [14, 22, 16, 1, 'px'],
        'heading_size' => [28, 80, 56, 2, 'px'],
        'line_height' => [1.2, 2, 1.6, 0.05, ''],
        'animation_duration' => [0, 800, 200, 50, 'ms'],
        'surface_elevation' => [0, 40, 20, 2, 'px'],
        'border_width' => [0, 4, 1, 1, 'px'],
        'padding' => [0, 128, 32, 4, 'px'],
        'gap' => [0, 64, 24, 4, 'px'],
        'opacity' => [0.1, 1, 1, 0.05, '%'],
        'items_per_row' => [1, 4, 3, 1, ''],
        'limit' => [1, 50, 12, 1, ''],
        'map_zoom' => [1, 19, 14, 1, ''],
        'map_height' => [200, 700, 360, 20, 'px'],
        'mobile_items' => [2, 5, 4, 1, ''],
    ];

    public static function rules(string $key): array
    {
        [$min, $max, , $step] = self::RANGES[$key];

        return ['numeric', 'between:' . $min . ',' . $max, new ValidSliderStep((float) $min, (float) $step)];
    }

    public static function validate(array $values): array
    {
        $rules = [];

        foreach (array_intersect_key($values, self::RANGES) as $key => $value) {
            $rules[$key] = self::rules($key);
        }
        Validator::make($values, $rules)->validate();

        return $values;
    }

    /** Apply UI defaults to incomplete form state only for non-persistent previews. */
    public static function forPreview(array $values): array
    {
        foreach (array_intersect_key($values, self::RANGES) as $key => $value) {
            if ($value === null || $value === '' || ! is_numeric($value)) {
                $values[$key] = self::RANGES[$key][2];

                continue;
            }

            $values[$key] = self::value($key, $value);
        }

        return $values;
    }

    public static function value(string $key, mixed $value): float|int
    {
        [$min, $max, $default, $step] = self::RANGES[$key];
        $number = is_numeric($value) ? (float) $value : $default;

        return max($min, min($max, $min + round(($number - $min) / $step) * $step));
    }
}
