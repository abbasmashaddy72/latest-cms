<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Concerns;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Base\Models\City;
use Modules\Base\Models\Country;
use Modules\Base\Models\State;
use Modules\Tenant\Models\Plan;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\RuntimeDatabaseTemplate;
use Tests\Support\TestRecordSeeder;

trait CommercialFixtures
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:' . base64_encode(str_repeat('x', 32)),
            'activitylog.enabled' => false,
        ]);
        Queue::fake();
        $migrate = function (): void {
            self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        };

        if ($this instanceof FilamentRuntimeTestCase) {
            RuntimeDatabaseTemplate::initialize(DB::connection(), $migrate);
        } else {
            $migrate();
        }
        TestRecordSeeder::create(Country::class, [
            'id' => 101,
            'name' => 'India',
            'iso2' => 'IN',
        ]);
        TestRecordSeeder::create(State::class, [
            'id' => 4012,
            'name' => 'Telangana',
            'country_id' => 101,
        ]);
        TestRecordSeeder::create(City::class, [
            'id' => 1,
            'name' => 'Hyderabad',
            'country_id' => 101,
            'state_id' => 4012,
        ]);
    }

    protected function identity(string $suffix): array
    {
        return [
            'id' => (string) Str::uuid(),
            'company_name' => 'Company ' . $suffix,
            'company_email' => $suffix . '@example.test',
            'company_phone_no' => '+91' . str_pad((string) sprintf('%u', crc32($suffix)), 10, '0', STR_PAD_LEFT),
            'company_address' => '',
            'contact_person_name' => 'Admin',
            'contact_person_no' => '+91' . str_pad((string) sprintf('%u', crc32($suffix)), 10, '0', STR_PAD_LEFT),
            'country_id' => 101,
            'state_id' => 4012,
            'city_id' => 1,
        ];
    }

    protected function plan(array $extra = []): Plan
    {
        return Plan::create([
            'title' => ['en' => 'Professional'],
            'price' => '1000.00',
            'duration_in_months' => 1,
            'is_active' => true,
            'has_trial' => true,
            'no_of_trial_days' => 7,
            'enabled_modules' => ['crm'],
            ...$extra,
        ]);
    }
}
