<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use InvalidArgumentException;
use Modules\Base\Contracts\PermissionMigration;
use Modules\Comms\Models\Campaign;
use Modules\Comms\Models\Template;
use Modules\Comms\Policies\CampaignPolicy;
use Modules\Comms\Policies\TemplatePolicy;
use Modules\HRM\Models\Department;
use Modules\HRM\Services\OrganizationAccessService;
use Modules\IAM\Authorization\RecordScope;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\IAM\Models\AuthorizationScope;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\Permission;
use Modules\IAM\Models\Role;
use Modules\IAM\Models\TenantUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class PermissionMigrationTest extends FilamentRuntimeTestCase
{
    public static function panels(): array
    {
        return [['central', 'web'], ['insure360', 'tenant']];
    }

    #[DataProvider('panels')]
    public function test_renames_and_collision_merges_preserve_role_and_direct_grants_without_cross_guard_changes(string $panel, string $guard): void
    {
        $this->enterPanel($panel);
        $class = $guard === 'web' ? CentralUser::class : TenantUser::class;
        $user = TestRecordSeeder::create($class, ['is_active' => true]);
        $role = Role::create(['name' => 'Scoped migration fixture', 'guard_name' => $guard]);
        $user->assignRole($role);
        $mapping = config('insure360-shield.modules.comms.permission_migrations');
        $expected = [];
        $foreign = Permission::findOrCreate('delete_message::automation', 'customer');

        foreach ($mapping as $old => $new) {
            $permission = Permission::findOrCreate($old, $guard);
            $role->givePermissionTo($permission);
            $user->givePermissionTo($permission);

            if ($new !== null) {
                $expected[] = $new;
            }
        }
        $migrator = app(PermissionMigration::class);
        $valid = app(ShieldPermissionCatalogue::class)->forModule('comms');
        $result = $migrator->migrate($guard, $valid);
        self::assertSame(count($expected), $result['merged']);
        self::assertSame(count($mapping) - count($expected), $result['retired']);
        self::assertEqualsCanonicalizing($expected, $role->fresh()->permissions->pluck('name')->all());
        self::assertEqualsCanonicalizing($expected, $user->fresh()->permissions->pluck('name')->all());
        self::assertTrue($foreign->fresh()->exists);
        self::assertSame([
            'renamed' => 0,
            'merged' => 0,
            'retired' => 0,
        ], $migrator->migrate($guard, $valid));
        self::assertFalse($user->fresh()->can('delete_campaign'));
        self::assertFalse($user->fresh()->can('delete_template'));
    }

    #[DataProvider('panels')]
    public function test_missing_destination_is_renamed_in_place_and_unavailable_targets_are_preserved_for_later_sync(string $panel, string $guard): void
    {
        $this->enterPanel($panel);
        Permission::query()
            ->where('guard_name', $guard)
            ->where('name', 'delete_event_campaign')
            ->firstOrFail()
            ->delete();
        $source = Permission::findOrCreate('delete_message::automation', $guard);
        $id = $source->getKey();
        $migrator = app(PermissionMigration::class);
        self::assertSame(0, $migrator->migrate($guard, [], 'Comms')['renamed']);
        self::assertSame('delete_message::automation', $source->fresh()->name);
        self::assertSame(1, $migrator->migrate($guard, ['delete_event_campaign'], 'Comms')['renamed']);
        self::assertSame('delete_event_campaign', Permission::query()->findOrFail($id)->name);
        $this->expectException(InvalidArgumentException::class);
        $migrator->migrate($guard === 'web' ? 'tenant' : 'web', ['delete_event_campaign']);
    }

    public function test_generator_previews_and_unrelated_module_selections_leave_legacy_grants_untouched(): void
    {
        $this->enterPanel('central');
        $legacy = Permission::findOrCreate('delete_message::automation', 'web');
        $role = Role::create(['name' => 'Generation migration fixture', 'guard_name' => 'web']);
        $role->givePermissionTo($legacy);
        $this->artisan('permissions:generate', [
            '--scope' => 'central',
            '--module' => 'Comms',
            '--dry-run' => true,
        ])->assertSuccessful();
        self::assertTrue(Permission::query()->whereKey($legacy->id)->exists());
        self::assertSame(['delete_message::automation'], $role->fresh()->permissions->pluck('name')->all());
        $this->artisan('permissions:generate', [
            '--scope' => 'central',
            '--module' => 'Payment',
            '--no-super-admin-sync' => true,
        ])->assertSuccessful();
        self::assertTrue(Permission::query()->whereKey($legacy->id)->exists());
        $this->artisan('permissions:generate', [
            '--scope' => 'central',
            '--module' => 'Comms',
            '--no-super-admin-sync' => true,
        ])->assertSuccessful();
        self::assertFalse(Permission::query()->whereKey($legacy->id)->exists());
        self::assertSame(['delete_event_campaign'], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_existing_reporting_manager_permission_keeps_its_department_scope_and_does_not_grant_department_crud(): void
    {
        $this->enterPanel('insure360');
        $user = TestRecordSeeder::create(TenantUser::class, ['is_active' => true]);
        $user->givePermissionTo('assign_reporting_manager');
        $department = TestRecordSeeder::create(Department::class);
        $other = TestRecordSeeder::create(Department::class);
        AuthorizationScope::create([
            'user_id' => $user->id,
            'resource_key' => 'department:assign_reporting_manager',
            'scope' => RecordScope::Department,
            'department_ids' => [$department->id],
        ]);
        $access = app(OrganizationAccessService::class);
        self::assertTrue($access->canManageReporting($user, $department));
        self::assertFalse($access->canManageReporting($user, $other));
        self::assertFalse($user->can('update_department'));
        self::assertFalse($user->can('manage_reporting_department'));
    }

    #[DataProvider('panels')]
    public function test_scoped_campaign_and_template_policies_keep_record_boundaries_after_migration(string $panel, string $guard): void
    {
        $this->enterPanel($panel);
        $class = $guard === 'web' ? CentralUser::class : TenantUser::class;
        $user = TestRecordSeeder::create($class, ['is_active' => true]);
        $user->givePermissionTo(['delete_event_campaign', 'delete_dlt_template']);
        $campaigns = new CampaignPolicy;
        $templates = new TemplatePolicy;
        self::assertTrue($campaigns->delete($user, new Campaign(['workflow_type' => 'event'])));
        self::assertFalse($campaigns->delete($user, new Campaign(['workflow_type' => 'scheduled'])));
        self::assertTrue($templates->delete($user, new Template(['providers' => ['sms']])));
        self::assertFalse($templates->delete($user, new Template(['providers' => ['mail']])));
        self::assertFalse($templates->delete($user, new Template(['providers' => ['sms', 'mail']])));
        $user->syncPermissions(['delete_campaign', 'delete_template']);
        self::assertFalse($campaigns->delete($user, new Campaign(['workflow_type' => 'event'])));
        self::assertTrue($campaigns->delete($user, new Campaign(['workflow_type' => 'scheduled'])));
        self::assertFalse($templates->delete($user, new Template(['providers' => ['sms']])));
        self::assertTrue($templates->delete($user, new Template(['providers' => ['mail']])));
        self::assertFalse($campaigns->deleteAny($user));
        self::assertFalse($templates->deleteAny($user));
    }
}
