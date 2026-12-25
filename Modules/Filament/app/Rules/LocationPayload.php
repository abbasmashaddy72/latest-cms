<?php

declare(strict_types=1);

namespace Modules\Filament\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class LocationPayload implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Leaflet initializes optional pickers with null coordinates even before
        // a marker is selected. Treat this as an unset location, not an error.
        // A partially selected location is still invalid.
        if ($value === null || $value === [] || (is_array($value)
            && ($value['latitude'] ?? null) === null
            && ($value['longitude'] ?? null) === null)) {
            return;
        }

        if (! is_array($value)) {
            $fail(__('filament-infrastructure::labels.location.invalid'));

            return;
        }
        $validator = validator($value, [
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'location_accuracy' => 'nullable|numeric|min:0',
            'formatted_address' => 'nullable|string|max:2000',
        ]);

        if ($validator->fails()) {
            $fail(__('filament-infrastructure::labels.location.invalid'));
        }
    }
}
