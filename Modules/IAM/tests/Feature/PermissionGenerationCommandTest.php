<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\Permission;
use Modules\IAM\Models\Role;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

/** Requires installed Composer packages and the configured test database. */
class PermissionGenerationCommandTest extends TestCase
{
    public function test_override_preserves_surviving_direct_grants_roles_and_other_guards(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        self::assertSame(0, Artisan::call('permissions:generate', ['--scope' => 'central']));
        $actor = TestRecordSeeder::create(CentralUser::class, ['is_active' => true]);
        $role = Role::firstOrCreate(['name' => 'Normal generation role', 'guard_name' => 'web']);
        $role->givePermissionTo('view_payment');
        $actor->assignRole($role);
        $actor->givePermissionTo('view_account');
        $otherGuard = Permission::findOrCreate('external_guard_sentinel', 'customer');

        self::assertSame(0, Artisan::call('permissions:generate', [
            '--scope' => 'central',
            '--override' => true,
            '--force' => true,
        ]), Artisan::output());
        self::assertTrue($actor->fresh()->hasDirectPermission('view_account'));
        self::assertTrue($actor->fresh()->hasRole($role));
        self::assertTrue($role->fresh()->hasPermissionTo('view_payment'));
        self::assertTrue(Permission::query()->whereKey($otherGuard->id)->where('guard_name', 'customer')->exists());
        self::assertTrue(Permission::query()->where('name', 'widget_AccountingRecordSummary')->where('guard_name', 'web')->exists());
        self::assertTrue(Permission::query()->where('name', 'view_api')->where('guard_name', 'web')->exists());
        self::assertFalse(Permission::query()->where('name', 'widget_ApiOverviewStats')->where('guard_name', 'web')->exists());
    }

    public function test_central_accounting_generation_respects_context_specific_transaction_permissions(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        self::assertSame(0, Artisan::call('permissions:generate', [
            '--scope' => 'central',
            '--module' => 'Acct',
        ]));

        self::assertTrue(Permission::query()->where('guard_name', 'web')->where('name', 'related_transaction')->exists());
        self::assertFalse(Permission::query()->where('guard_name', 'web')->where('name', 'policy_transaction')->exists());
    }

    public function test_central_generation_is_idempotent_and_dry_run_never_changes_grants(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $role = Role::firstOrCreate(['name' => 'Shield Generation Audit', 'guard_name' => 'web']);
        $grantedBefore = $role->permissions()->pluck('name')->all();
        $totalBefore = Permission::query()->where('guard_name', 'web')->count();

        self::assertSame(0, Artisan::call('permissions:generate', [
            '--scope' => 'central',
            '--module' => 'Payment',
            '--dry-run' => true,
        ]));
        self::assertSame($totalBefore, Permission::query()->where('guard_name', 'web')->count());

        self::assertSame(0, Artisan::call('permissions:generate', [
            '--scope' => 'central',
            '--module' => 'Payment',
        ]));
        self::assertTrue(Permission::query()->where('name', 'view_payment')->where('guard_name', 'web')->exists());
        $afterFirstRun = Permission::query()->where('guard_name', 'web')->count();

        self::assertSame(0, Artisan::call('permissions:generate', [
            '--scope' => 'central',
            '--module' => 'Payment',
        ]));
        self::assertSame($afterFirstRun, Permission::query()->where('guard_name', 'web')->count());
        self::assertSame($grantedBefore, $role->fresh()
            ->permissions()
            ->pluck('name')
            ->all());
    }

    public function test_inventory_mode_is_read_only_and_panel_scoped(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $path = 'storage/generated/evidence/iam-permission-inventory-test.json';
        $file = base_path($path);
        $before = Permission::query()
            ->where('guard_name', 'web')
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        try {
            self::assertSame(0, Artisan::call('permissions:generate', [
                '--scope' => 'central',
                '--panel' => 'central',
                '--inventory-only' => true,
                '--inventory-json' => $path,
            ]));
            self::assertFileExists($file);
            $inventory = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('read_only', $inventory['mode']);
            self::assertSame('web', $inventory['contexts']['central']['guard']);
            self::assertSame('central', $inventory['contexts']['central']['panel_filter']);
            self::assertSame(
                count($inventory['contexts']['central']['expected']),
                $inventory['contexts']['central']['expected_count']
            );
            self::assertSame(
                count($inventory['contexts']['central']['missing']),
                $inventory['contexts']['central']['missing_count']
            );
            self::assertSame($before, Permission::query()
                ->where('guard_name', 'web')
                ->pluck('name')
                ->sort()
                ->values()
                ->all());
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function test_inventory_rejects_override_or_unrestricted_file_paths_without_mutation(): void
    {
        self::assertSame(2, Artisan::call('permissions:generate', [
            '--scope' => 'central',
            '--override' => true,
            '--inventory-only' => true,
        ]));
        self::assertSame(2, Artisan::call('permissions:generate', [
            '--scope' => 'central',
            '--inventory-json' => 'storage/generated/evidence/ignored.json',
        ]));
    }
}
