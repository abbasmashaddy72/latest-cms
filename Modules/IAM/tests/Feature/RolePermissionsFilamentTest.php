<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Developer\Filament\Central\Pages\ComplianceFindings;
use Modules\Developer\Filament\Central\Resources\IssueResource;
use Modules\IAM\Filament\Resources\RoleResource;
use Modules\IAM\Filament\Resources\RoleResource\Pages\CreateRole;
use Modules\IAM\Filament\Resources\RoleResource\Pages\EditRole;
use Modules\IAM\Filament\Resources\RoleResource\Pages\ViewRole;
use Modules\IAM\Filament\Resources\UserResource\Pages\ListUsers;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\Role;
use Modules\IAM\Models\TenantUser;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class RolePermissionsFilamentTest extends FilamentRuntimeTestCase
{
    public function test_role_badges_count_only_users_visible_to_the_actor_in_one_query(): void
    {
        $this->enterPanel('central');
        $actor = auth('web')->user();
        $role = Role::findOrCreate('Badge Fixture', 'web');
        $actor->syncRoles([$role]);
        $actor->syncPermissions([]);
        TestRecordSeeder::create(CentralUser::class)->assignRole($role);
        $connection = $actor->getConnection();

        $connection->enableQueryLog();
        $tabs = (new ListUsers)->getTabs();
        $total = 0;
        foreach ($tabs as $key => $tab) {
            if ($key !== 'all') {
                $total += (int) $tab->getBadge();
            }
        }
        $counts = array_filter($connection->getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'tab_count_'));
        $connection->disableQueryLog();

        self::assertSame(1, $total);
        self::assertSame('1', $tabs[$role->name]->getBadge());
        self::assertCount(1, $counts);
    }

    public function test_role_view_reuses_disabled_edit_form_and_links_to_the_edit_page(): void
    {
        $this->enterPanel('insure360');
        $role = Role::create(['name' => 'Read-only Permissions Role', 'guard_name' => 'tenant']);
        $role->givePermissionTo('delete_event_campaign');

        Livewire::test(ViewRole::class, ['record' => $role->getRouteKey()])
            ->assertFormFieldDisabled('name')
            ->assertFormFieldDisabled('guard_name')
            ->assertSchemaComponentHidden('select_all')
            ->assertFormFieldDisabled('custom_comms_automated_campaigns')
            ->assertSchemaStateSet(['custom_comms_automated_campaigns' => ['delete_event_campaign']])
            ->assertActionVisible('edit')
            ->assertActionHasUrl('edit', RoleResource::getUrl('edit', ['record' => $role]))
            ->assertActionDoesNotExist('save');
    }

    public function test_role_view_hides_the_edit_link_and_denies_the_edit_page_without_update_authorization(): void
    {
        $this->enterPanel('insure360');
        $role = Role::create(['name' => 'View-only navigation role', 'guard_name' => 'tenant']);
        $viewer = TestRecordSeeder::create(TenantUser::class, ['is_active' => true]);
        $viewer->givePermissionTo(['view_any_role', 'view_role']);
        $this->actingAs($viewer, 'tenant');

        Livewire::test(ViewRole::class, ['record' => $role->getRouteKey()])
            ->assertSuccessful()
            ->assertFormFieldDisabled('name')
            ->assertActionHidden('edit');
        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])->assertForbidden();
    }

    public function test_duplicate_role_names_are_rejected_and_current_role_name_is_valid_on_edit(): void
    {
        $this->enterPanel('insure360');
        $record = Role::create(['name' => 'Runtime Restricted Role', 'guard_name' => 'tenant']);
        Livewire::test(CreateRole::class)->fillForm(['name' => $record->name, 'guard_name' => 'tenant'])->call('create')->assertHasFormErrors(['name' => 'unique']);
        Livewire::test(EditRole::class, ['record' => $record->getRouteKey()])->fillForm(['name' => $record->name])->call('save')->assertHasNoFormErrors();
        self::assertSame('Runtime Restricted Role', $record->fresh()->name);
        self::assertSame('tenant', $record->fresh()->guard_name);
        self::assertSame(0, $record->permissions()->count());
    }

    public function test_role_names_are_unique_within_the_guard_and_submitted_guards_cannot_cross_contexts(): void
    {
        $this->enterPanel('insure360');
        $external = Role::create(['name' => 'Shared role label', 'guard_name' => 'customer']);
        Livewire::test(CreateRole::class)
            ->fillForm(['name' => $external->name, 'guard_name' => 'web'])
            ->call('create')
            ->assertHasNoFormErrors();
        self::assertTrue(Role::query()->where('name', $external->name)->where('guard_name', 'tenant')->exists());
        self::assertSame('customer', $external->fresh()->guard_name);
        self::assertFalse(Role::query()->where('name', $external->name)->where('guard_name', 'web')->exists());
    }

    public function test_select_all_covers_every_registered_permission_checkbox_list(): void
    {
        $this->enterPanel('insure360');
        $groups = RoleResource::permissionCheckboxGroups();
        $selected = RoleResource::selectAllPermissionStates(true);

        self::assertNotEmpty($groups);
        self::assertSame(array_keys($groups), array_keys($selected));
        $delegable = array_fill_keys(RoleResource::delegablePanelPermissionNames(), true);

        foreach ($groups as $field => $options) {
            self::assertEqualsCanonicalizing(array_keys($options), $selected[$field], "Checkbox field {$field} was not fully selected.");
            self::assertSame([], array_diff_key($options, $delegable), "Checkbox field {$field} offered a non-delegable grant.");
        }

        foreach (RoleResource::selectAllPermissionStates(false) as $values) {
            self::assertSame([], $values);
        }
    }

    public function test_select_all_change_updates_form_state_without_granting_another_panel(): void
    {
        $this->enterPanel('central');
        $selected = RoleResource::selectAllPermissionStates(true);

        self::assertNotEmpty($selected);
        self::assertNotContains('manage_website_settings', array_merge(...array_values($selected)));
        self::assertEqualsCanonicalizing(
            RoleResource::delegablePanelPermissionNames(),
            array_values(array_unique(array_merge(...array_values($selected)))),
        );
        self::assertEmpty(array_diff(
            RoleResource::delegablePanelPermissionNames(),
            RoleResource::panelPermissionNames(),
        ));

        $field = array_key_first(array_filter($selected));
        self::assertNotNull($field);
        Livewire::test(CreateRole::class)
            ->set('data.select_all', true)
            ->assertSet('data.' . $field, $selected[$field])
            ->set('data.select_all', false)
            ->assertSet('data.' . $field, []);
    }

    public function test_developer_custom_access_surfaces_use_declared_permissions_without_phantom_crud(): void
    {
        $this->enterPanel('central');

        $names = RoleResource::panelPermissionNames();
        $groups = RoleResource::permissionCheckboxGroups();
        $offered = array_values(array_unique(array_merge(...array_values(array_map('array_keys', $groups)))));

        foreach ([
            'view_developer',
            'manage_developer_issues',
            'view_architecture_compliance',
            'manage_architecture_findings',
            'page_AuthorizationInspector',
        ] as $name) {
            self::assertContains($name, $names);
        }

        foreach ([
            'view_any_compliance::finding',
            'create_compliance::finding',
            'delete_issue',
            'view_any_issue',
            'page_PermissionInspector',
        ] as $name) {
            self::assertNotContains($name, $names, "Phantom permission [{$name}] must not be offered by RoleResource.");
            self::assertNotContains($name, $offered);
        }

        self::assertContains(IssueResource::class, Filament::getCurrentOrDefaultPanel()->getResources());
        self::assertContains(ComplianceFindings::class, Filament::getCurrentOrDefaultPanel()->getPages());
    }

    public function test_tenant_inspector_uses_its_declared_shared_permission(): void
    {
        $this->enterPanel('insure360');

        self::assertContains('page_AuthorizationInspector', RoleResource::panelPermissionNames());
        self::assertNotContains('page_TenantAuthorizationInspector', RoleResource::panelPermissionNames());
    }
}
