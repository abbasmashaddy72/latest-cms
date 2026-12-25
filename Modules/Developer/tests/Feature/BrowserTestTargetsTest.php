<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use InvalidArgumentException;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\Developer\Services\BrowserTestInventory;
use Modules\Developer\Services\BrowserTestTargets;
use Modules\Tenant\Models\Tenant;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class BrowserTestTargetsTest extends TestCase
{
    use CommercialFixtures;

    public function test_database_discovery_only_lists_active_ready_tenants_without_changing_them(): void
    {
        config(['app.url' => 'https://insure360.test', 'tenancy.central_domains' => ['insure360.test']]);

        foreach (['ready', 'pending', 'inactive'] as $state) {
            $tenant = TestRecordSeeder::create(Tenant::class, ['provisioning_status' => $state === 'pending' ? 'pending' : 'ready', 'is_active' => $state !== 'inactive']);
            $tenant->domains()->create(['domain' => $state . '.insure360.test']);
        }
        $before = Tenant::query()->get()->toArray();
        $result = app(BrowserTestTargets::class)->discover();
        self::assertSame(['ready.insure360.test'], array_column($result['tenants'], 'domain'));
        self::assertSame($before, Tenant::query()->get()->toArray());
        self::assertFalse(tenancy()->initialized);
    }

    public function test_discovers_registered_login_paths_and_sorts_tenant_domains_without_exposing_database_configuration(): void
    {
        $panels = app(BrowserTestInventory::class)->export()['panels'];
        $result = app(BrowserTestTargets::class)->resolve('https://insure360.test/', ['insure360.test'], [
            ['tenant_id' => 'b', 'domain' => 'z.insure360.test'],
            ['tenant_id' => 'a', 'domain' => 'demo.insure360.test'],
            ['tenant_id' => 'central', 'domain' => 'insure360.test'],
            ['tenant_id' => 'public', 'domain' => 'public.example.com'],
        ], $panels);
        self::assertSame('https://insure360.test', $result['central']);
        self::assertSame('https://insure360.test/cadmin/login', $result['logins']['central']);
        self::assertSame(['demo.insure360.test', 'z.insure360.test'], array_column($result['tenants'], 'domain'));
        self::assertSame('https://demo.insure360.test/insure360/login', $result['tenants'][0]['logins']['tenant']);
        self::assertSame('https://demo.insure360.test/cms/login', $result['tenants'][0]['logins']['cms-tenant']);
        self::assertArrayNotHasKey('database', $result);
    }

    public function test_uses_actual_login_route_and_preserves_local_development_port(): void
    {
        $panels = app(BrowserTestInventory::class)->export()['panels'];

        foreach ($panels as &$panel) {
            foreach ($panel['routes'] as &$route) {
                if ($route['name'] === 'filament.insure360.auth.login') {
                    $route['uri'] = '/broker/sign-in';
                }
            }
            unset($route);
        }
        unset($panel);
        $result = app(BrowserTestTargets::class)->resolve('http://insure360.test:8000', ['insure360.test'], [['tenant_id' => 'a', 'domain' => 'demo.insure360.test']], $panels);
        self::assertSame('http://demo.insure360.test:8000/broker/sign-in', $result['tenants'][0]['logins']['tenant']);
    }

    public function test_rejects_an_app_hostname_that_is_not_a_central_domain(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(BrowserTestTargets::class)->resolve('https://tenant.test', ['insure360.test'], [], []);
    }

    public function test_rejects_public_and_credential_embedded_app_urls(): void
    {
        foreach ([
            'https://example.com',
            'https://user:password@insure360.test',
            'https://insure360.test/path',
            'http://224.0.0.1',
        ] as $url) {
            try {
                app(BrowserTestTargets::class)->resolve($url, ['insure360.test'], [], []);
                self::fail('Unsafe target accepted');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('local HTTP(S)', $error->getMessage());
            }
        }
    }
}
