<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Carbon\Carbon;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Modules\Acct\Filament\Widgets\StatFinanceOverview;
use Modules\Base\Support\LocalizedDateTimeFormats;
use Modules\Filament\Widgets\ReportTable;
use Modules\Filament\Widgets\WidgetCatalogue;
use Modules\InCore\Filament\Pages\CustomerReport;
use Modules\InCore\Filament\Pages\InsuranceCompanyReport;
use Modules\InCore\Filament\Pages\RenewalDashboard;
use Modules\InCore\Filament\Resources\InsuranceCompanyResource\Pages\ViewInsuranceCompany;
use Modules\InCore\Filament\Resources\InsuranceCompanyResource\Widgets\TableTdsOverview;
use Modules\InCore\Filament\Widgets\LineOfBusiness\CustomerPolicyOverview;
use Modules\InCore\Filament\Widgets\Records\MultiStatFinancialPolicyOverview;
use Modules\InCore\Filament\Widgets\Records\StatPolicyOverview;
use Modules\InCore\Filament\Widgets\Records\TableIntermediaryCode;
use Modules\InCore\Filament\Widgets\Records\TableTargetOverview;
use Modules\InCore\Models\Agent;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\InsuranceCompany;
use Modules\InCore\Models\IntermediaryCode;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class ResourceSurfaceAuditTest extends FilamentRuntimeTestCase
{
    public function test_record_widgets_are_restored_on_their_resource_and_excluded_from_dashboards(): void
    {
        $this->enterPanel('insure360');

        foreach (Filament::getCurrentPanel()->getResources() as $resource) {
            foreach ($resource::getRelations() as $manager) {
                if (! is_string($manager)) {
                    continue;
                }
                self::assertTrue(is_subclass_of($manager, RelationManager::class), $resource . ': ' . $manager);
                $model = new ($resource::getModel());
                $relationship = $manager::getRelationshipName();
                self::assertTrue(method_exists($model, $relationship), $resource . ': ' . $relationship);
                self::assertInstanceOf(Relation::class, $model->{$relationship}());
            }
        }
        $company = InsuranceCompany::create([
            'name' => 'Audit insurer',
            'line_of_businesses' => ['motor'],
            'is_active' => true,
        ]);
        $catalogue = app(WidgetCatalogue::class);
        $widgets = [
            MultiStatFinancialPolicyOverview::class,
            StatPolicyOverview::class,
            TableIntermediaryCode::class,
            TableTargetOverview::class,
            TableTdsOverview::class,
            StatFinanceOverview::class,
        ];

        foreach ($widgets as $widget) {
            self::assertTrue($catalogue->allowsClass($widget, 'insure360'), $widget);
        }
        self::assertSame([], $catalogue->eligible('insure360', onlyClasses: $widgets));
        Livewire::test(ViewInsuranceCompany::class, ['record' => $company->getRouteKey()])
            ->assertSuccessful()
            ->assertSeeInOrder(['Company Overview', 'Finance Overview', 'Intermediary Code'])
            ->assertSeeLivewire(MultiStatFinancialPolicyOverview::class)
            ->assertSeeLivewire(TableIntermediaryCode::class)
            ->assertSeeLivewire(TableTargetOverview::class)
            ->assertSeeLivewire(TableTdsOverview::class);
        $overview = Livewire::test(MultiStatFinancialPolicyOverview::class, ['record' => $company])->assertSuccessful();
        $overview->call('selectWidget', 1)
            ->assertSuccessful()
            ->assertSet('currentWidget', 1)
            ->assertSee('Total Policies');
        $overview->call('selectWidget', 100)->assertForbidden();

        $page = Livewire::test(RenewalDashboard::class)->assertSuccessful();
        self::assertTrue(CustomerPolicyOverview::canView());
        self::assertLessThan(strpos($page->html(), 'Renewal &amp; Transfer Business'), strpos($page->html(), 'Date Range'));
    }

    public function test_record_widgets_reject_missing_records_and_revoked_record_permissions(): void
    {
        $this->enterPanel('insure360');
        $company = InsuranceCompany::create(['name' => 'Restricted audit insurer', 'line_of_businesses' => ['motor']]);
        Livewire::test(TableTdsOverview::class)->assertForbidden();
        $actor = auth('tenant')->user();
        $actor->syncRoles([]);
        $actor->syncPermissions(['widget_TableTdsOverview']);

        Livewire::test(TableTdsOverview::class, ['record' => $company])->assertForbidden();
    }

    public function test_customer_report_uses_the_native_table_after_authorized_filter_selection(): void
    {
        $this->enterPanel('insure360');
        $customer = TestRecordSeeder::create(Customer::class);
        Livewire::test(CustomerReport::class)
            ->set('filters.dateRange', today()->format('d/m/Y') . ' - ' . today()->format('d/m/Y'))
            ->set('filters.customer_id', $customer->getKey())
            ->assertSuccessful()
            ->assertSee('fi-ta-table', escape: false);
    }

    public function test_company_native_table_preserves_selection_binding_and_the_existing_limit(): void
    {
        $this->enterPanel('insure360');
        $company = InsuranceCompany::create([
            'name' => 'Native report insurer',
            'line_of_businesses' => ['motor'],
            'is_active' => true,
        ]);
        $agent = TestRecordSeeder::create(Agent::class);
        $code = TestRecordSeeder::create(IntermediaryCode::class, [
            'insurance_company_id' => $company->id,
            'agent_id' => $agent->id,
            'type' => 'irda_agent',
        ]);
        $page = Livewire::test(InsuranceCompanyReport::class)
            ->set('filters.dateRange', today()->format('d/m/Y') . ' - ' . today()->format('d/m/Y'))
            ->set('filters.insurance_company_id', $company->id)
            ->set('filters.intermediary_code_id', $code->id)
            ->call('loadTable')
            ->assertSuccessful()
            ->assertSee('fi-ta-table', escape: false);
        self::assertSame('selectedItems', $page->instance()->getTable()->getCurrentSelectionLivewireProperty());
        self::assertSame(100, $page->instance()->getTable()->getMaxSelectableRecords());
        $page->call('replaceSelection', [5, 9])->assertSet('selectedItems', [5, 9]);
        $page->callAction(TestAction::make('clearReportSelection')->table())->assertSet('selectedItems', []);
        $page->call('replaceSelection', range(1, 101))->assertHasErrors('ids');
    }

    public function test_native_report_tables_search_sort_and_paginate_without_recalculating_values(): void
    {
        $rows = [
            [
                'name' => 'alpha',
                'amount' => '₹1,000.01 (Credit)',
                'running_balance' => '1,000.01',
                'transaction_date_time' => '01 Jan 2026, 10:00',
            ],
            [
                'name' => 'beta',
                'amount' => '₹9.99 (Credit)',
                'running_balance' => '1,010.00',
                'transaction_date_time' => '31 Dec 2025, 10:00',
            ],
        ];
        $widget = Livewire::test(ReportTable::class, [
            'reportColumns' => [
                ['field' => 'name', 'label' => 'Name'],
                ['field' => 'transaction_date_time', 'label' => 'Date'],
                ['field' => 'amount', 'label' => 'Amount'],
                ['field' => 'running_balance', 'label' => 'Running balance'],
            ],
            'reportRows' => $rows,
            'reportSummary' => ['running_balance' => 'Summary balance remains 1,010.00'],
        ])
            ->call('loadTable')
            ->assertSuccessful()
            ->assertSee('Summary balance remains 1,010.00')
            ->sortTable('amount');
        $records = collect($widget->instance()->getTableRecords()->items());
        self::assertSame(['beta', 'alpha'], $records->pluck('name')->all());
        self::assertSame(['1,010.00', '1,000.01'], $records->pluck('running_balance')->all());
        $widget->sortTable('transaction_date_time')->assertSuccessful();
        self::assertSame(['beta', 'alpha'], collect($widget->instance()->getTableRecords()->items())->pluck('name')->all());
        $widget->searchTable('beta')->assertSuccessful();
        self::assertSame(['beta'], collect($widget->instance()->getTableRecords()->items())->pluck('name')->all());

        $widget = Livewire::test(ReportTable::class, [
            'reportColumns' => [['field' => 'name', 'label' => 'Name']],
            'reportRows' => array_map(fn (int $index): array => ['name' => 'row-' . $index], range(1, 30)),
        ])->call('loadTable')->assertSuccessful();
        self::assertSame(30, $widget->instance()->getTableRecords()->total());
        self::assertCount(25, $widget->instance()->getTableRecords()->items());
        $widget->call('gotoPage', 2)->assertSuccessful();
        self::assertCount(5, $widget->instance()->getTableRecords()->items());
        $html = Blade::render('<x-report.table :columns="$columns" :rows="$rows" />', [
            'columns' => [['field' => 'name', 'label' => 'Name']],
            'rows' => [(object) ['name' => 'Object ledger entry', 'private_value' => 'DO_NOT_SERIALIZE_PRIVATE_FIELDS']],
        ]);
        self::assertStringContainsString('Object ledger entry', $html);
        self::assertStringNotContainsString('DO_NOT_SERIALIZE_PRIVATE_FIELDS', $html);
        $references = Livewire::test(ReportTable::class, [
            'reportColumns' => [['field' => 'reference', 'label' => 'Reference']],
            'reportRows' => [['reference' => 'A100'], ['reference' => 'B2']],
        ])->call('loadTable')->sortTable('reference')->assertSuccessful();
        self::assertSame(['A100', 'B2'], $references->instance()
            ->getTableRecords()
            ->pluck('reference')
            ->all());
        $dated = Livewire::test(ReportTable::class, [
            'reportColumns' => [['field' => 'issued_date', 'label' => 'Issued Date']],
            'reportRows' => [['issued_date' => 46023]],
        ])->call('loadTable')->assertSuccessful()->assertSee(Carbon::parse('2026-01-01')->format(LocalizedDateTimeFormats::date()));
        self::assertSame(46023, $dated->instance()->getTableRecords()->first()['issued_date']);
    }
}
