<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Livewire\Livewire;
use Modules\Developer\Filament\Central\Pages\PermissionInspector;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\IAM\Filament\Pages\TenantAuthorizationInspector;
use Modules\IAM\Models\CentralUser;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class CentralPermissionInspectorTest extends FilamentRuntimeTestCase
{
    public function test_central_inspector_requires_shared_shield_page_custom_inspect_and_developer_grants(): void
    {
        $this->enterPanel('central');

        $actor = TestRecordSeeder::create(CentralUser::class, ['is_active' => true]);
        $actor->givePermissionTo(Permission::findOrCreate('inspect_authorization', 'web'));
        $actor->givePermissionTo(Permission::findOrCreate('view_developer', 'web'));
        $this->actingAs($actor, 'web');

        self::assertFalse(PermissionInspector::canAccess());
        $actor->givePermissionTo(Permission::findOrCreate('page_AuthorizationInspector', 'web'));
        self::assertTrue(PermissionInspector::canAccess());
        Livewire::test(PermissionInspector::class)->assertSuccessful();
        self::assertContains('page_AuthorizationInspector', app(ShieldPermissionCatalogue::class)->forModule('iam'));
        self::assertNotContains('page_PermissionInspector', app(ShieldPermissionCatalogue::class)->forModule('developer'));
    }

    public function test_central_inspector_denies_missing_custom_or_developer_grants(): void
    {
        $this->enterPanel('central');

        $actor = TestRecordSeeder::create(CentralUser::class, ['is_active' => true]);
        $actor->givePermissionTo(Permission::findOrCreate('inspect_authorization', 'web'));
        $actor->givePermissionTo(Permission::findOrCreate('page_AuthorizationInspector', 'web'));
        $this->actingAs($actor, 'web');

        self::assertFalse(PermissionInspector::canAccess());

        $actor->givePermissionTo(Permission::findOrCreate('view_developer', 'web'));
        self::assertTrue(PermissionInspector::canAccess());

        $actor->revokePermissionTo('inspect_authorization');
        self::assertFalse(PermissionInspector::canAccess());

        $actor->givePermissionTo(Permission::findOrCreate('inspect_authorization', 'web'));
        $actor->revokePermissionTo('page_AuthorizationInspector');
        self::assertFalse(PermissionInspector::canAccess());
    }

    public function test_one_manifest_permission_is_owned_by_iam_for_both_panels(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);

        self::assertContains('page_AuthorizationInspector', $catalogue->forPanels(['central'], ['iam']));
        self::assertContains('page_AuthorizationInspector', $catalogue->forPanels(['insure360'], ['iam']));
        self::assertNotContains('page_TenantAuthorizationInspector', $catalogue->forModule('iam'));
        self::assertNotContains('page_PermissionInspector', $catalogue->forModule('developer'));
        self::assertTrue($catalogue->usesCustomAccess(PermissionInspector::class, 'pages'));
        self::assertTrue($catalogue->usesCustomAccess(TenantAuthorizationInspector::class, 'pages'));
        self::assertSame(
            'page_AuthorizationInspector',
            (new ReflectionMethod(PermissionInspector::class, 'getPermissionName'))->invoke(null),
        );
        self::assertSame(
            'page_AuthorizationInspector',
            (new ReflectionMethod(TenantAuthorizationInspector::class, 'getPermissionName'))->invoke(null),
        );
    }
}
