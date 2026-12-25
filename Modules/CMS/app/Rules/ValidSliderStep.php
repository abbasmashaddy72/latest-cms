<?php

declare(strict_types=1);

namespace Modules\CMS\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Laravel validation object: Filament must not evaluate a Laravel $attribute callback. */
final class ValidSliderStep implements ValidationRule
{
    public function __construct(private readonly float $min, private readonly float $step) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value)) {
            return; // The numeric rule reports the type error.
        }

        $steps = ((float) $value - $this->min) / $this->step;

        if (abs($steps - round($steps)) > 0.00001) {
            $fail(__('cms::labels.website.invalid_step'));
        }
    }
}
