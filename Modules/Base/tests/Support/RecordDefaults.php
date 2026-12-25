<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Support;

use Modules\Base\Models\City;
use Modules\Base\Models\Country;
use Modules\Base\Models\State;
use RuntimeException;
use Tests\Support\TestRecordSeeder;

/** Module-owned test-only record defaults, not production demo data. */
final class RecordDefaults
{
    private static int $geographicId = 900000;

    public static function raw(string $class, array $attributes, array $context, array $person, array $credentials, string $key): array
    {
        $defaults = match (true) {
            $class === Country::class => [
                'id' => ++self::$geographicId,
                'name' => 'Test Country ' . $key,
                'iso2' => fake()->countryCode(),
                'currency' => 'INR',
                'currency_symbol' => '₹',
            ],
            $class === State::class => [
                'name' => 'Test State ' . $key,
                'country_id' => $attributes['country_id'] ?? TestRecordSeeder::create(Country::class)->getKey(),
                'country_code' => 'IN',
            ],
            $class === City::class => self::city($attributes, $key),
            default => throw new RuntimeException('No test record seed definition for ' . $class),
        };

        return array_replace($defaults, $attributes);
    }

    private static function city(array $attributes, string $key): array
    {
        $state = isset($attributes['state_id']) ? State::findOrFail($attributes['state_id']) : TestRecordSeeder::create(State::class, array_intersect_key($attributes, ['country_id' => true]));

        return [
            'name' => 'Test City ' . $key,
            'state_id' => $state->getKey(),
            'country_id' => $attributes['country_id'] ?? $state->country_id,
            'country_code' => 'IN',
            'state_code' => 'TS',
            'latitude' => '17.00000000',
            'longitude' => '78.00000000',
        ];
    }
}
