<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\API\Filament\Central\Widgets\ApiOverviewStats;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\IAM\Models\Permission;
use Tests\Support\FilamentRuntimeTestCase;

class FilamentAccessAuditTest extends FilamentRuntimeTestCase
{
    public function test_central_audit_uses_the_shared_api_grant_for_widgets(): void
    {
        $this->enterPanel('central')->widgets([ApiOverviewStats::class]);
        Permission::query()
            ->where('guard_name', 'web')
            ->where('name', 'view_api')
            ->firstOrFail()
            ->delete();

        self::assertSame(1, Artisan::call('permissions:audit-access', [
            '--scope' => 'central',
            '--panel' => 'central',
            '--strict' => true,
        ]));
        self::assertStringContainsString('view_api', Artisan::output());
        self::assertStringNotContainsString('widget_ApiOverviewStats', Artisan::output());
    }

    public function test_shield_audit_is_read_only_detects_missing_keys_and_resets_between_calls(): void
    {
        $this->enterPanel('insure360');
        $arguments = [
            '--scope' => 'tenant',
            '--tenant' => $this->runtimeTenant->id,
            '--panel' => 'insure360',
            '--strict' => true,
        ];
        $names = app(ModulePermissionCatalogue::class)->baselineFor('tenant');
        self::assertNotEmpty($names);
        $before = Permission::query()->count();
        self::assertSame(0, Artisan::call('permissions:audit-access', $arguments), Artisan::output());
        self::assertSame($before, Permission::query()->count());
        $name = $names[0];
        $permission = Permission::query()
            ->where('name', $name)
            ->where('guard_name', 'tenant')
            ->firstOrFail();
        $roleIds = $permission->roles()->pluck('id')->all();
        $permission->delete();
        self::assertSame(1, Artisan::call('permissions:audit-access', $arguments));
        self::assertStringContainsString('missing_permission', Artisan::output());
        Permission::findOrCreate($name, 'tenant')->roles()->sync($roleIds);
        self::assertSame(0, Artisan::call('permissions:audit-access', $arguments), Artisan::output());
    }
}
