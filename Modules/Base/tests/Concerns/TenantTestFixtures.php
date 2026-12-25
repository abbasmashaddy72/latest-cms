<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Tenant\Cache\TenantCacheBootstrapper;
use Modules\Tenant\Filesystem\SafeFilesystemTenancyBootstrapper;
use Modules\Tenant\Jobs\ProvisionTenant;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;
use Modules\Tenant\Services\TenantOnboarding;
use Modules\Tenant\Services\TenantProvisioner;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\RuntimeTenantProvisioner;

trait TenantTestFixtures
{
    use CommercialFixtures {
        setUp as commercialSetup;
    }

    private string $phaseDirectory;

    private array $phaseClients = [];

    protected function setUp(): void
    {
        $this->commercialSetup();
        $this->phaseDirectory = sys_get_temp_dir() . '/insure360-phase03-' . Str::uuid();
        mkdir($this->phaseDirectory, 0700);
        $this->app->useDatabasePath($this->phaseDirectory);
        config([
            'database.connections.sqlite.journal_mode' => 'MEMORY',
            'tenant.signup.domain_suffix' => 'example.test',
            'database.connections.sqlite.synchronous' => 'OFF',
            'tenancy.bootstrappers' => [
                DatabaseTenancyBootstrapper::class,
                TenantCacheBootstrapper::class,
                SafeFilesystemTenancyBootstrapper::class,
                QueueTenancyBootstrapper::class,
            ],
        ]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->phaseDirectory)) {
                if (tenancy()->initialized) {
                    tenancy()->end();
                }
                DB::purge('tenant');

                foreach ($this->phaseClients as $tenant) {
                    File::deleteDirectory(storage_path('app/tenants/' . $tenant->id));
                    File::deleteDirectory(storage_path('app/public/tenants/' . $tenant->id));
                }
                File::deleteDirectory($this->phaseDirectory);
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function phaseTenant(string $key, array $modules = ['hrm']): Tenant
    {
        return app(TenantContext::class)->central(function () use ($key, $modules): Tenant {
            $tenant = app(TenantOnboarding::class)->create($this->identity($key), strtolower($key) . '.example.test', $this->plan(['enabled_modules' => $modules]));
            $this->phaseClients[] = $tenant;
            if (($this->mariaDbTestDatabases ?? null) !== null) {
                $this->mariaDbTestDatabases->createTenant($tenant);
            }
            (new ProvisionTenant((string) $tenant->id))->handle(app($this instanceof FilamentRuntimeTestCase
                ? RuntimeTenantProvisioner::class
                : TenantProvisioner::class));

            return $tenant;
        });
    }
}
