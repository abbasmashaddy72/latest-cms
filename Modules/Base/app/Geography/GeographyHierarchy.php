<?php

declare(strict_types=1);

namespace Modules\Base\Geography;

use Illuminate\Validation\ValidationException;
use Modules\Base\Models\City;
use Modules\Base\Models\Country;
use Modules\Base\Models\State;

class GeographyHierarchy
{
    public function validate(mixed $country, mixed $state, mixed $city, bool $nullable = false): void
    {
        if ($nullable && $country === null && $state === null && $city === null) {
            return;
        }
        $errors = [];

        if (! $country || ! Country::query()->whereKey($country)->exists()) {
            $errors['country_id'] = 'Select a valid country from the geographic catalogue.';
        }

        if ($state !== null && ! State::query()->whereKey($state)->where('country_id', $country)->exists()) {
            $errors['state_id'] = 'Select a state within the selected country.';
        }

        if ($city !== null && ! City::query()->whereKey($city)->where('country_id', $country)->where('state_id', $state)->exists()) {
            $errors['city_id'] = 'Select a city within the selected state and country.';
        }

        if (! $nullable && $state === null) {
            $errors['state_id'] = 'A state is required.';
        }

        if (! $nullable && $city === null) {
            $errors['city_id'] = 'A city is required.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
