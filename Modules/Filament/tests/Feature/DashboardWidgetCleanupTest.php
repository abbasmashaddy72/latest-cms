<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\DTOs\AccessDecision;
use Modules\Filament\Models\DashboardLayout;
use Modules\Filament\Pages\WidgetCatalogue;
use Modules\Filament\Widgets\DashboardComposition;
use Modules\Filament\Widgets\ReportTable;
use Modules\InCore\Enums\LineOfBusinessEnum;
use Modules\InCore\Filament\Pages\Dashboard;
use Modules\InCore\Filament\Pages\RenewalDashboard;
use Modules\InCore\Filament\Resources\OldPolicyResource\Pages\ManageOldPolicies;
use Modules\InCore\Filament\Widgets\LineOfBusiness\CustomerPolicyOverview;
use Modules\InCore\Filament\Widgets\LineOfBusiness\StatPoliciesWidget;
use Modules\InCore\Filament\Widgets\Pages\OldPolicySummary;
use Modules\InCore\Models\OldPolicy;
use Modules\InCore\Models\RenewalResponse;
use Modules\InCore\Services\InsuranceLineRegistry;
use Modules\InMotor\Models\MotorPolicy;
use ReflectionMethod;
use Tests\Support\FilamentRuntimeTestCase;

class DashboardWidgetCleanupTest extends FilamentRuntimeTestCase
{
    public function test_business_dashboards_ignore_retired_widgets_including_saved_selections(): void
    {
        $this->enterPanel('insure360');
        $composition = app(DashboardComposition::class);

        foreach (Dashboard::widgetCatalogueDefinitions() as $id => $definition) {
            $available = $composition->availableForDashboard('insure360', $id, $definition['available']);
            self::assertNotEmpty($available);
            self::assertArrayNotHasKey('incore_stat_policies_renewal_widget', $available);
            self::assertArrayNotHasKey('incore_stats_old_policy_renewals_widget', $available);
        }

        $available = $composition->availableForDashboard('insure360', 'configurable-dashboard', []);

        foreach (['incore', 'motor', 'health', 'life', 'sme'] as $module) {
            self::assertArrayNotHasKey($module . '_stat_policies_renewal_widget', $available);
            self::assertArrayNotHasKey($module . '_stats_old_policy_renewals_widget', $available);
        }
        DashboardLayout::query()
            ->create([
                'user_id' => auth('tenant')->id(),
                'panel' => 'insure360:overall-dashboard',
                'widget_ids' => [
                    'incore_stat_policies_renewal_widget',
                    'incore_stats_old_policy_renewals_widget',
                    'incore_stat_policies_widget',
                    'incore_stat_policies_widget',
                ],
                'schema_version' => 1,
            ]);
        self::assertSame(Dashboard::widgetCatalogueDefaults(), (new Dashboard)->getWidgets());
        DashboardLayout::query()
            ->where('panel', 'insure360:overall-dashboard')
            ->firstOrFail()
            ->update(['widget_ids' => []]);
        self::assertSame([], (new Dashboard)->getWidgets());
        $composition->resetForDashboard('insure360', 'dashboard');
        self::assertFalse(DashboardLayout::query()->where('panel', 'insure360:overall-dashboard')->exists());
        self::assertSame(Dashboard::widgetCatalogueDefaults(), (new Dashboard)->getWidgets());

        $access = Mockery::mock(ModuleAccess::class);
        $access->shouldReceive('decide')->andReturnUsing(fn (string $module): AccessDecision => new AccessDecision(
            $module,
            $module === 'motor' ? 'unavailable' : 'allowed',
            'widget_cleanup_test',
        ));
        app()->instance(ModuleAccess::class, $access);
        $models = (new ReflectionMethod(RenewalDashboard::class, 'policyModels'))->invoke(new RenewalDashboard);
        self::assertNotContains(MotorPolicy::class, $models);
        self::assertNotContains(MotorPolicy::class, app(InsuranceLineRegistry::class)->policyModels());
    }

    public function test_obsolete_panel_layout_falls_back_to_the_configurable_catalogue(): void
    {
        $this->enterPanel('insure360');
        $composition = app(DashboardComposition::class);
        $eligible = $composition->availableForDashboard('insure360', 'configurable-dashboard', []);
        self::assertNotEmpty($eligible);

        $layout = DashboardLayout::create([
            'user_id' => auth('tenant')->id(),
            'panel' => 'insure360',
            'widget_ids' => ['retired-dashboard-widget'],
            'schema_version' => 1,
        ]);

        $connection = $layout->getConnection();
        $connection->enableQueryLog();

        try {
            self::assertSame(array_slice(array_keys($eligible), 0, 24), $composition->selectedForDashboard('insure360', 'configurable-dashboard', [], []));
            $layoutReads = array_filter($connection->getQueryLog(), fn (array $entry): bool => str_contains($entry['query'], 'from "' . $layout->getTable() . '"'));
            self::assertCount(1, $layoutReads);
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }
    }

    public function test_consolidated_lob_retains_saved_layout_and_returns_from_catalogue_to_active_tab(): void
    {
        $this->enterPanel('insure360');
        self::assertArrayHasKey('motor-dashboard', Dashboard::widgetCatalogueDefinitions());
        DashboardLayout::create([
            'user_id' => auth('tenant')->id(),
            'panel' => 'insure360:motor-dashboard',
            'widget_ids' => [],
            'schema_version' => 1,
        ]);
        $dashboard = new Dashboard;
        $dashboard->activeTab = 'motor';
        self::assertSame([], $dashboard->getWidgets());
        $catalogue = Livewire::withQueryParams(['dashboard' => 'motor-dashboard'])->test(WidgetCatalogue::class)->assertSuccessful();
        self::assertStringContainsString('lob=motor', $catalogue->instance()->dashboardReturnUrl());
        self::assertStringContainsString('/dashboard', $catalogue->instance()->dashboardReturnUrl());
    }

    public function test_each_dashboard_tab_manages_its_own_widgets_order_and_live_header_link(): void
    {
        $this->enterPanel('insure360');
        $dashboard = Livewire::test(Dashboard::class)->assertSuccessful();
        $definitions = Dashboard::widgetCatalogueDefinitions();
        self::assertSame(['dashboard', 'motor-dashboard', 'health-dashboard', 'life-dashboard', 'sme-dashboard'], array_keys($definitions));
        $composition = app(DashboardComposition::class);
        $saved = [];

        foreach ($definitions as $id => $definition) {
            $tab = $definition['parameters']['lob'];
            $dashboard->set('activeTab', $tab)->assertSuccessful();
            self::assertSame(WidgetCatalogue::getUrl(['dashboard' => $id]), $dashboard->instance()->getAction('manageWidgets')->getUrl());
            $catalogue = Livewire::withQueryParams(['dashboard' => $id])->test(WidgetCatalogue::class)->assertSuccessful();
            self::assertSame(array_keys($definitions), array_keys($catalogue->instance()->dashboardChoices()));
            $ids = array_keys($catalogue->instance()->catalogue());
            self::assertNotEmpty($ids);
            $selected = array_slice(array_reverse($ids), 0, 2);
            $catalogue->set('selected', $selected)->call('saveLayout')->assertSuccessful();
            self::assertSame($selected, $composition->selectedForDashboard('insure360', $id, $definition['defaults'], $definition['available']));
            $saved[$id] = $dashboard->instance()->getWidgets();
            self::assertNotEmpty($saved[$id]);
            self::assertStringContainsString('lob=' . $tab, $catalogue->instance()->dashboardReturnUrl());
        }

        foreach ($definitions as $id => $definition) {
            $dashboard->set('activeTab', $definition['parameters']['lob'])->assertSuccessful();
            self::assertEquals($saved[$id], $dashboard->instance()->getWidgets());
            self::assertEquals($saved[$id], $composition->widgetsForDashboard('insure360', $id, $definition['defaults'], $definition['available']));
        }
        self::assertSame(5, DashboardLayout::query()->where('user_id', auth('tenant')->id())->count());
        self::assertEmpty(array_intersect($definitions['dashboard']['available'], $definitions['motor-dashboard']['available']));
    }

    public function test_widget_catalogue_does_not_accept_disabled_or_unauthorized_line_layouts(): void
    {
        $this->enterPanel('insure360', ['motor']);
        $catalogue = Livewire::withQueryParams(['dashboard' => 'dashboard'])->test(WidgetCatalogue::class)->assertSuccessful();
        self::assertSame(['dashboard', 'motor-dashboard'], array_keys($catalogue->instance()->dashboardChoices()));
        Livewire::withQueryParams(['dashboard' => 'health-dashboard'])->test(WidgetCatalogue::class)->assertNotFound();
        $actor = auth('tenant')->user();
        $actor->syncRoles([]);
        $actor->syncPermissions(['page_Dashboard', 'page_WidgetCatalogue', 'manage_dashboard_layout']);
        Livewire::withQueryParams(['dashboard' => 'motor-dashboard'])->test(WidgetCatalogue::class)->assertNotFound();
    }

    public function test_old_policy_resource_preserves_records_without_header_widgets(): void
    {
        $this->enterPanel('insure360');
        $record = OldPolicy::create([
            'policy_number' => 'cleanup-preserved',
            'line_of_business' => LineOfBusinessEnum::Motor,
            'end_date' => today(),
        ]);
        $page = Livewire::test(ManageOldPolicies::class)
            ->call('loadTable')
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$record]);

        self::assertSame([OldPolicySummary::class], (new ReflectionMethod(ManageOldPolicies::class, 'getHeaderWidgets'))->invoke($page->instance()));
        $this->assertModelExists($record);
        RenewalResponse::create([
            'renewable_type' => $record->getMorphClass(),
            'renewable_id' => $record->getKey(),
            'contact_method' => 'call',
            'outcome' => 'interested',
            'contacted_at' => '2026-10-28 12:00:00',
        ]);
        $dashboard = new RenewalDashboard;
        $query = new ReflectionMethod(RenewalDashboard::class, 'responseQuery');
        self::assertSame(1, $query->invoke($dashboard)->count());
        $dashboard->filters = ['dateRange' => '01/11/2026 - 30/11/2026'];
        self::assertSame(0, $query->invoke($dashboard)->count());
        $dashboard->filters = ['dateRange' => '01/10/2026 - 31/10/2026'];
        self::assertSame(1, $query->invoke($dashboard)->count());
    }

    public function test_customers_and_payments_stay_on_overall_and_retention_stays_on_renewals(): void
    {
        $this->enterPanel('insure360');
        Livewire::test(CustomerPolicyOverview::class)
            ->assertSuccessful()
            ->assertSee('Customers &amp; Payments', escape: false)
            ->assertDontSee('Renewed Customers');
        Livewire::test(CustomerPolicyOverview::class, ['renewalOnly' => true])
            ->assertSuccessful()
            ->assertSee('Renewal & Transfer Business')
            ->assertDontSee('Partial Payment');
        Livewire::test(StatPoliciesWidget::class)->assertSuccessful()->assertDontSee('Renewed Policies with Bounced Cheques');
        $page = Livewire::test(RenewalDashboard::class)
            ->assertSuccessful()
            ->assertSeeLivewire(CustomerPolicyOverview::class)
            ->assertSee('Date Range')
            ->assertSee('Renewed Policies with Bounced Cheques')
            ->assertSeeLivewire(ReportTable::class);
        self::assertSame('', $page->get('filters.dateRange'));
        $page->set('filters.dateRange', '01/09/2026 - 30/09/2026')->assertSuccessful();
        self::assertSame('Sep-2026', $page->instance()->dashboardData()['months'][0]['month']);
        $page->set('filters.dateRange', '')->assertSuccessful();
    }

    public function test_expiry_filter_updates_counts_and_forecast_and_rejects_invalid_periods(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 28)->startOfDay());
        Schema::create('renewal_period_fixtures', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->date('end_date');
            $table->date('renewed_at')->nullable();
            $table->decimal('final_premium', 15, 2);
        });

        foreach ([
            [
                'status' => 'active',
                'end_date' => '2026-10-20',
                'final_premium' => '100.00',
            ],
            [
                'status' => 'active',
                'end_date' => '2026-10-28',
                'final_premium' => '40.00',
            ],
            [
                'status' => 'active',
                'end_date' => '2026-11-05',
                'final_premium' => '150.00',
            ],
            [
                'status' => 'active',
                'end_date' => '2026-10-10',
                'renewed_at' => '2026-10-27',
                'final_premium' => '75.00',
            ],
            [
                'status' => 'cancelled',
                'end_date' => '2026-11-05',
                'final_premium' => '900.00',
            ],
        ] as $attributes) {
            RenewalPeriodPolicyFixture::create($attributes);
        }
        $page = new RenewalPeriodDashboardFixture;
        $metrics = new ReflectionMethod(RenewalDashboard::class, 'productMetrics');
        $forecast = new ReflectionMethod(RenewalDashboard::class, 'monthlyForecast');
        $connection = (new RenewalPeriodPolicyFixture)->getConnection();
        $connection->enableQueryLog();

        try {
            $default = $metrics->invoke($page, 'Motor', RenewalPeriodPolicyFixture::class);
            self::assertCount(1, $connection->getQueryLog());
            $connection->flushQueryLog();
            self::assertCount(6, $forecast->invoke($page));
            self::assertCount(6, $connection->getQueryLog());
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }

        self::assertSame(3, $default['open']);
        self::assertSame(1, $default['renewed']);
        self::assertSame(1, $default['not_renewed']);
        self::assertSame(1, $default['due_today']);
        self::assertSame(0, $default['t_minus_7']);
        self::assertSame(1, $default['t_minus_15']);
        self::assertSame(1, $default['d_8_15']);
        self::assertSame(2, $default['next_30']);
        self::assertSame('290.00', $default['premium_up_for_renewal']);
        self::assertSame('100.00', $default['premium_at_risk']);
        self::assertSame(50.0, $default['retention']);

        $page->filters = ['dateRange' => '29/10/2026 - 10/11/2026'];
        $filtered = $metrics->invoke($page, 'Motor', RenewalPeriodPolicyFixture::class);
        self::assertSame(1, $filtered['open']);
        self::assertSame(0, $filtered['not_renewed']);
        self::assertSame(0, $filtered['renewed']);
        self::assertSame('150.00', $filtered['premium_up_for_renewal']);
        $months = $forecast->invoke($page);
        self::assertSame(['Oct-2026', 'Nov-2026'], array_column($months, 'month'));
        self::assertSame([0, 1], array_column($months, 'count'));
        self::assertSame(['0.00', '150.00'], array_column($months, 'premium'));

        foreach (['invalid', '31/10/2026 - 01/10/2026', '01/01/2024 - 31/12/2026'] as $range) {
            $page->filters = ['dateRange' => $range];

            try {
                $metrics->invoke($page, 'Motor', RenewalPeriodPolicyFixture::class);
                self::fail('Invalid periods must not reach the metrics query.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('dateRange', $exception->errors());
            }
        }
    }
}

class RenewalPeriodDashboardFixture extends RenewalDashboard
{
    protected function policyModels(): array
    {
        return ['Motor' => RenewalPeriodPolicyFixture::class];
    }
}

class RenewalPeriodPolicyFixture extends Model
{
    public $timestamps = false;

    protected $table = 'renewal_period_fixtures';

    protected $fillable = [
        'status',
        'end_date',
        'renewed_at',
        'final_premium',
    ];
}
