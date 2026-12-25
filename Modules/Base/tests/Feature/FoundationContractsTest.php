<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Artisan;
use Modules\Base\Models\Country;
use Modules\Tenant\Jobs\ProvisionTenant;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class FoundationContractsTest extends TestCase
{
    public function test_current_provisioning_payload_preserves_scalar_identity_and_connection(): void
    {
        $job = new ProvisionTenant('fixture-tenant-id');
        $serialized = serialize($job);
        $restored = unserialize($serialized, ['allowed_classes' => [ProvisionTenant::class]]);
        self::assertInstanceOf(ProvisionTenant::class, $restored);
        self::assertSame('fixture-tenant-id', $restored->tenantId);
        self::assertSame('central_provisioning', $restored->connection);
        self::assertStringNotContainsString('password', $serialized);
    }

    public function test_geography_morph_route_binding_and_translation_namespace_remain_usable(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $country = TestRecordSeeder::create(Country::class, ['name' => 'Fixture country']);
        self::assertSame('App\Models\Central\Country', $country->getMorphClass());
        self::assertSame(Country::class, Relation::getMorphedModel($country->getMorphClass()));
        $bound = (new Country)->resolveRouteBinding((string) $country->getKey());
        self::assertSame($country->getKey(), $bound->getKey());
        self::assertNotSame('base::messages.reports.shorten_range', __('base::messages.reports.shorten_range'));
    }
}
