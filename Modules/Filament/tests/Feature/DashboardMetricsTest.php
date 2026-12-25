<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Livewire\Livewire;
use Modules\Acct\Enums\AccountTypeEnum;
use Modules\Acct\Filament\Pages\AccountDashboard;
use Modules\Acct\Filament\Resources\AccountResource\Pages\ManageAccounts;
use Modules\Acct\Filament\Widgets\AccountingResourceSummary;
use Modules\Acct\Models\Account;
use Modules\Comms\Filament\Pages\CommsOperations;
use Modules\Comms\Filament\Pages\CommsOperations\Widgets\CommsDeliveryHealth;
use Modules\Comms\Filament\Resources\DeliveryLogResource\Pages\ManageDeliveryLogs;
use Modules\Comms\Filament\Resources\TemplateResource\Pages\ListTemplates;
use Modules\Comms\Models\DeliveryLog;
use Modules\Comms\Models\Template;
use Modules\CRM\Filament\Pages\LeadsDashboard;
use Modules\CRM\Models\Lead;
use Modules\CRM\Services\LeadVisibilityService;
use Modules\Filament\Widgets\StatisticsOverview;
use Modules\Filament\Widgets\WidgetCatalogue;
use Modules\HRM\Filament\Pages\HRMDashboard;
use Modules\InCore\Filament\Pages\Dashboard;
use Modules\InCore\Models\Customer;
use Modules\Support\Filament\Resources\TicketCategoryResource\Pages\ManageTicketCategories;
use Modules\Support\Filament\Resources\TicketCategoryResource\Widgets\TicketCategoryOverview;
use Modules\Support\Models\TicketCategory;
use Modules\Tenant\Dashboard\TenantHealth;
use Modules\Tenant\Dashboard\TenantUsageRegistry;
use Modules\Tenant\Filament\Central\Widgets\TenantDetail;
use ReflectionMethod;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class DashboardMetricsTest extends FilamentRuntimeTestCase
{
    public function test_client_detail_health_plan_and_usage_use_native_statistics_without_losing_metadata(): void
    {
        $this->enterPanel('central');
        $client = $this->phaseTenant('native-client-statistics', ['motor']);
        $this->mock(TenantHealth::class)
            ->shouldReceive('inspect')
            ->andReturn([
                'database' => true,
                'storage' => false,
                'modules' => ['incore', 'motor'],
                'error_code' => 'probe_fixture',
            ]);
        $this->mock(TenantUsageRegistry::class)->shouldReceive('summary')->andReturn(['incore' => ['Policies in fixture' => 6]]);
        Livewire::test(TenantDetail::class, ['record' => $client])
            ->assertSuccessful()
            ->assertSeeLivewire(StatisticsOverview::class)
            ->assertSee('fi-wi-stats-overview-stat', escape: false)
            ->assertSee('Policies in fixture')
            ->assertSee('probe_fixture')
            ->assertSee($client->company_name)
            ->assertSee(__('tenant::dashboard.statistics.health.database'))
            ->assertSee(__('tenant::blade.action_required_label'));
    }

    public function test_delivery_tabs_count_and_filter_the_same_records_including_search(): void
    {
        $this->enterPanel('central');
        $pending = DeliveryLog::create([
            'type' => 'sms',
            'recipients' => ['fixture@example.test'],
            'status' => 'pending',
            'route' => 'metrics-fixture',
        ]);
        $failed = DeliveryLog::create([
            'type' => 'sms',
            'recipients' => ['fixture@example.test'],
            'status' => 'failed',
            'route' => 'metrics-fixture',
        ]);
        DeliveryLog::create([
            'type' => 'sms',
            'recipients' => [],
            'status' => 'completed',
            'route' => 'unrelated',
        ]);

        $page = Livewire::test(ManageDeliveryLogs::class)
            ->searchTable('metrics-fixture')
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$pending, $failed]);
        $tabs = $page->instance()->getTabs();

        self::assertSame('2', $tabs['all']->getBadge());
        self::assertSame('1', $tabs['pending']->getBadge());
        self::assertSame('0', $tabs['completed']->getBadge());
        self::assertSame('Failed', $tabs['failed']->getLabel());
        $page->set('activeTab', 'failed')->assertCanSeeTableRecords([$failed])->assertCanNotSeeTableRecords([$pending]);
    }

    public function test_template_tabs_keep_distinct_labels_keys_and_provider_counts(): void
    {
        $this->enterPanel('central');
        $mail = Template::create([
            'name' => 'metrics-email-fixture',
            'key' => 'metrics-email-fixture',
            'title' => ['en' => 'Metrics email'],
            'providers' => ['mail'],
        ]);
        $app = Template::create([
            'name' => 'metrics-app-fixture',
            'key' => 'metrics-app-fixture',
            'title' => ['en' => 'Metrics app'],
            'providers' => ['database'],
        ]);

        $page = Livewire::test(ListTemplates::class)
            ->call('loadTable')
            ->searchTable('metrics-')
            ->assertSuccessful()
            ->assertSee('In-App')
            ->assertSee('Email');
        $tabs = $page->instance()->getTabs();

        self::assertSame('All', $tabs['all']->getLabel());
        self::assertSame('In-App', $tabs['notification']->getLabel());
        self::assertSame('Email', $tabs['email']->getLabel());
        self::assertSame('2', $tabs['all']->getBadge());
        self::assertSame('1', $tabs['email']->getBadge());
        $page->set('activeTab', 'email')->assertCanSeeTableRecords([$mail])->assertCanNotSeeTableRecords([$app]);
    }

    public function test_delivery_health_remains_authorized_on_its_page_and_is_excluded_from_dashboards(): void
    {
        $this->enterPanel('central');
        $catalogue = app(WidgetCatalogue::class);

        self::assertTrue($catalogue->allowsClass(CommsDeliveryHealth::class, 'central'));
        self::assertSame([], $catalogue->eligible('central', onlyClasses: [CommsDeliveryHealth::class]));
        self::assertSame([], $catalogue->resolve(['comms_delivery_health'], 'central'));
        Livewire::test(CommsOperations::class)->assertSuccessful()->assertSeeLivewire(CommsDeliveryHealth::class);
    }

    public function test_account_summary_uses_the_active_search_and_tab(): void
    {
        $this->enterPanel('central');
        TestRecordSeeder::create(Account::class, ['account_name' => 'metrics-cash', 'type' => AccountTypeEnum::CashAccount]);
        TestRecordSeeder::create(Account::class, ['account_name' => 'metrics-bank', 'type' => AccountTypeEnum::BankCurrent]);

        $page = Livewire::test(ManageAccounts::class)
            ->searchTable('metrics-')
            ->set('activeTab', 'cash_account')
            ->assertSuccessful();
        $properties = $page->instance()->getWidgetData();
        $properties['entity'] = 'accounts';
        $widget = Livewire::test(AccountingResourceSummary::class, $properties)->assertSuccessful();
        $stats = (new ReflectionMethod(AccountingResourceSummary::class, 'getStats'))->invoke($widget->instance());

        self::assertSame(['1', '0', '1'], array_map(fn ($stat): string => (string) $stat->getValue(), $stats));

        $page->searchTable('no-account-matches-this-search');
        $properties = ['entity' => 'accounts', ...$page->instance()->getWidgetData()];
        $widget = Livewire::test(AccountingResourceSummary::class, $properties)->assertSuccessful();
        $stats = (new ReflectionMethod(AccountingResourceSummary::class, 'getStats'))->invoke($widget->instance());

        self::assertSame(['0', '0', '0'], array_map(fn ($stat): string => (string) $stat->getValue(), $stats));
    }

    public function test_category_summary_counts_only_matching_categories(): void
    {
        $this->enterPanel('central');
        TicketCategory::create(['name' => 'metrics-visible-category', 'is_active' => true]);
        TicketCategory::create(['name' => 'other-category', 'is_active' => true]);
        $page = Livewire::test(ManageTicketCategories::class)->searchTable('metrics-visible')->assertSuccessful();
        $widget = Livewire::test(TicketCategoryOverview::class, $page->instance()->getWidgetData())->assertSuccessful();
        $stats = (new ReflectionMethod(TicketCategoryOverview::class, 'getStats'))->invoke($widget->instance());

        self::assertSame(['1', '1', '0'], array_map(fn ($stat): string => (string) $stat->getValue(), $stats));
    }

    public function test_business_dashboards_render_shared_filters_and_keep_their_default_periods(): void
    {
        $this->enterPanel('insure360');
        $this->travelTo(now()->setDate(2026, 10, 26));

        $customer = TestRecordSeeder::create(Customer::class);
        $inside = TestRecordSeeder::create(Lead::class, ['lead_for_customer_id' => $customer->id, 'lead_date_time' => '2026-09-30 23:59:59']);
        $outside = TestRecordSeeder::create(Lead::class, ['lead_for_customer_id' => $customer->id, 'lead_date_time' => '2026-10-01 00:00:00']);
        $ids = app(LeadVisibilityService::class)
            ->dashboardQuery(['dateRange' => '01/09/2026 - 30/09/2026'])
            ->whereKey([$inside->id, $outside->id])
            ->pluck('id')
            ->all();

        self::assertSame([$inside->id], $ids);

        foreach ([
            LeadsDashboard::class,
            HRMDashboard::class,
            AccountDashboard::class,
            Dashboard::class,
        ] as $dashboard) {
            $page = Livewire::test($dashboard)->assertSuccessful();
            self::assertSame(
                in_array($dashboard, [LeadsDashboard::class, HRMDashboard::class], true)
                    ? '01/10/2026 - 26/10/2026' : '26/10/2026 - 26/10/2026',
                $page->get('filters.dateRange'),
            );
            $page->set('filters.dateRange', '01/09/2026 - 30/09/2026')->assertSuccessful();
        }
        foreach (['motor', 'health', 'life', 'sme'] as $line) {
            Livewire::test(Dashboard::class)
                ->set('activeTab', $line)
                ->set('filters.dateRange', '01/09/2026 - 30/09/2026')
                ->assertSuccessful();
        }
    }
}
