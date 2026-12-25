<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\Developer\Developer\PermissionInventory;
use Tests\TestCase;

class PermissionReferenceInventoryTest extends TestCase
{
    public function test_inventory_uses_declared_page_names_and_accepts_owned_dependency_grants(): void
    {
        $inventory = app(PermissionInventory::class);
        $iam = $inventory->scan(module_path('IAM', 'app'));
        self::assertNotContains('page_ExternalResetPassword', $iam);
        self::assertNotContains('page_TenantAuthorizationInspector', $iam);
        self::assertNotContains('page_PermissionInspector', $inventory->scan(module_path('Developer', 'app')));
        self::assertNotContains('page_CommsSettings', $inventory->scan(module_path('Comms', 'app')));
        self::assertContains('view_manager_reports', $inventory->scan(module_path('CRM', 'app')));
        self::assertSame(0, Artisan::call('infrastructure:permissions-inventory'), Artisan::output());
    }
}
