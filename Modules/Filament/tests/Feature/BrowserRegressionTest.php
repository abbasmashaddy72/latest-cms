<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Support\Facades\FilamentAsset;
use Livewire\Livewire;
use Modules\HRM\Filament\Resources\AttendanceResource\Pages\AttendanceHistory;
use Modules\HRM\Filament\Resources\AttendanceResource\Pages\ManageAttendances;
use Modules\HRM\Models\Attendance;
use Modules\HRM\Models\Employee;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\InCore\Filament\Pages\Dashboard;
use Modules\InCore\Filament\Widgets\All\TableCreatedByOverview;
use Modules\InCore\Filament\Widgets\LineOfBusiness\TableAgentsOverview;
use Modules\InCore\Filament\Widgets\LineOfBusiness\TableBrokersOverview;
use Modules\InCore\Filament\Widgets\LineOfBusiness\TableInsuranceCompaniesOverview;
use Modules\InCore\Filament\Widgets\LineOfBusiness\TableSubAgentsOverview;
use ReflectionMethod;
use Rmsramos\Activitylog\Resources\Activitylog\ActivitylogResource;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class BrowserRegressionTest extends FilamentRuntimeTestCase
{
    public function test_overview_widget_permissions_use_current_shield_api_without_bypassing_policies(): void
    {
        $this->enterPanel('insure360');

        foreach ([
            TableAgentsOverview::class,
            TableSubAgentsOverview::class,
            TableBrokersOverview::class,
            TableInsuranceCompaniesOverview::class,
            TableCreatedByOverview::class,
        ] as $class) {
            $permission = (new ReflectionMethod($class, 'getWidgetPermission'))->invoke(null);
            self::assertSame('widget_' . class_basename($class), $permission);
            self::assertTrue($class::canViewDomain(), $class);
        }
    }

    public function test_dashboard_uses_its_declared_permission_and_honors_revocation(): void
    {
        $this->enterPanel('insure360');
        $user = auth('tenant')->user();
        $user->syncRoles([]);
        $user->syncPermissions(['page_Dashboard']);

        self::assertTrue(Dashboard::canAccess());

        $user->revokePermissionTo('page_Dashboard');

        self::assertFalse(Dashboard::canAccess());
    }

    public function test_attendance_pages_render_translated_native_attributes_for_search_and_approved_corrections(): void
    {
        $this->enterPanel('insure360');
        $this->travelTo(now()->startOfMonth()->addDays(14));
        $employee = Employee::query()->firstOrFail();

        foreach ([ManageAttendances::class => today()->subDay(), AttendanceHistory::class => today()->subMonthNoOverflow()] as $page => $date) {
            TestRecordSeeder::create(Attendance::class, [
                'employee_id' => $employee->id,
                'date' => $date,
                'approved_by' => auth('tenant')->id(),
                'approved_at' => now(),
            ]);
            $component = Livewire::test($page)->assertSuccessful();
            $html = $component->html();
            self::assertStringNotContainsString(':placeholder="__(', $html);
            self::assertStringNotContainsString(':title="__(', $html);
            self::assertStringContainsString('title="' . e(__('hrm::blade.request_approved_correction')) . '"', $html);
            $keys = $page === ManageAttendances::class ? ['search_employee_details'] : ['employee_search_terms', 'search_month', 'search_year'];

            foreach ($keys as $key) {
                self::assertStringContainsString('placeholder="' . e(__('hrm::blade.' . $key)) . '"', $html);
            }

            $component->set('employeeSearch', 'No matching employee')->assertSuccessful()->assertSee(__('hrm::blade.attendance.no_employees'));
        }
    }

    public function test_central_user_view_and_edit_hydrate_without_a_media_model(): void
    {
        $this->enterPanel('central');
        $record = TestRecordSeeder::create(CentralUser::class, []);

        foreach (['view', 'edit'] as $page) {
            Livewire::test(UserResource::getPages()[$page]->getPage(), ['record' => $record->getRouteKey()])->assertSuccessful()->assertSchemaStateSet(['name' => $record->name]);
        }
    }

    public function test_tenant_user_keeps_the_avatar_field_and_existing_profile_state(): void
    {
        $this->enterPanel('insure360');
        $record = TestRecordSeeder::create(TenantUser::class, []);
        Livewire::test(UserResource::getPages()['edit']->getPage(), ['record' => $record->getRouteKey()])
            ->assertSuccessful()
            ->assertFormFieldExists('avatar')
            ->assertSchemaStateSet(['name' => $record->name]);
    }

    public function test_activity_record_renders_with_complete_plugin_configuration(): void
    {
        $this->enterPanel('central');
        $record = Activity::create([
            'log_name' => 'default',
            'description' => 'Browser regression fixture',
            'event' => 'updated',
            'properties' => ['attributes' => ['name' => 'new'], 'old' => ['name' => 'old']],
        ]);
        Livewire::test(ActivitylogResource::getPages()['view']->getPage(), ['record' => $record->getRouteKey()])
            ->assertSuccessful()
            ->assertSchemaStateSet(['description' => 'Browser regression fixture']);

        foreach (['hide_restore_action', 'hide_resource_action', 'hide_restore_model_action'] as $key) {
            self::assertIsBool(config('filament-activitylog.resources.' . $key));
        }
    }

    public function test_support_screenshot_script_is_served_locally_without_weakening_csp(): void
    {
        $this->enterPanel('insure360');
        $html = view('support::components.whatsapp-support')->render();
        self::assertStringNotContainsString('cdn.jsdelivr.net', $html);
        self::assertStringContainsString(FilamentAsset::getScriptSrc('html2canvas', package: 'support'), $html);
        self::assertStringContainsString('data-navigate-once', $html);
        self::assertStringContainsString('window.location', $html);
    }
}
