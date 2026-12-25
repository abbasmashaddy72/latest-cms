<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\IAM\Models\Permission;
use Modules\Tenant\Permissions\CentralPermissionSynchronizer;
use Modules\Tenant\Permissions\PermissionSynchronizer;
use Modules\Tenant\Services\ModuleManager;
use Tests\TestCase;

class ScopedPermissionSeedingTest extends TestCase
{
    use TenantTestFixtures { setUp as private setUpFixtures; }

    protected function setUp(): void
    {
        $this->setUpFixtures();
    }

    public function test_central_seed_does_not_import_tenant_motor_policy_permissions(): void
    {
        $names = app(CentralPermissionSynchronizer::class)->sync();
        self::assertNotContains('view_any_motor::policy', $names);
        self::assertFalse(Permission::query()->where('guard_name', 'web')->where('name', 'view_any_motor::policy')->exists());
    }

    public function test_tenant_permissions_survive_accounting_disable_without_importing_central_plan_resource(): void
    {
        $tenant = $this->phaseTenant('tenant-permission-scope', ['motor', 'acct']);
        $enabled = app(PermissionSynchronizer::class)->sync($tenant)['valid'];
        self::assertNotContains('view_any_plan', $enabled);

        $tenant->getConnection()->table('tenant_module_states')->updateOrInsert(
            ['tenant_id' => $tenant->getTenantKey(), 'module_key' => 'acct'],
            ['state' => 'disabled', 'updated_at' => now()],
        );
        app(ModuleManager::class)->refreshForTenant($tenant);
        $disabled = app(PermissionSynchronizer::class)->sync($tenant)['valid'];
        self::assertSame($enabled, $disabled);
    }
}
