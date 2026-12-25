<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature\Exhaustive;

use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Acct\Enums\AccountTypeEnum;
use Modules\Acct\Filament\Widgets\AccountingRecordSummary;
use Modules\Acct\Filament\Widgets\StatFinanceOverview;
use Modules\Acct\Models\Account;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\Filament\Contracts\RequiresRecord;
use Modules\InCore\Enums\ImportStatus;
use Modules\InCore\Filament\Central\Pages\CommissionGridVisualInspector;
use Modules\InCore\Filament\Resources\InsuranceCompanyResource\Widgets\TableTdsOverview;
use Modules\InCore\Filament\Widgets\LineOfBusiness\TableClaimsOverview;
use Modules\InCore\Models\Central\CommissionGridSample;
use Modules\InCore\Models\InsuranceCompany;
use Modules\InCore\Services\CommissionVisualInspector;
use Modules\Support\Filament\Resources\TicketResource\Widgets\TicketViewOverview;
use Modules\Support\Models\Ticket;
use Modules\Tenant\Filament\Central\Resources\TenantResource\Pages\TenantSetup;
use Modules\Tenant\Filament\Central\Resources\TenantResource\Pages\TenantWorkbookResults;
use Modules\Tenant\Filament\Central\Widgets\TenantDetail;
use Modules\Tenant\Models\WorkbookImport;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\RuntimeCases;
use Tests\Support\TestRecordSeeder;

/** Shared Livewire assertions, sharded only for ParaTest scheduling. */
abstract class RegisteredPageWidgetSurfaceRuntimeBaseTestCase extends FilamentRuntimeTestCase
{
    protected const SHARDS = 6;

    protected const SHARD = 0;

    public static function pages(): iterable
    {
        yield from RuntimeCases::shardedSurfaces('pages', static::SHARD, static::SHARDS);
    }

    public static function declaredWidgets(): iterable
    {
        yield from RuntimeCases::shardedSurfaces('widgets', static::SHARD, static::SHARDS);
    }

    #[DataProvider('declaredWidgets')]
    public function test_each_declared_module_widget_executes_its_queries(string $panel, string $widget, array $properties): void
    {
        $this->enterPanel($panel);

        if ($widget === TableClaimsOverview::class && $properties === []) {
            Livewire::test($widget)->assertForbidden();

            return;
        }

        $portalWidget = str_starts_with($widget, 'Modules\\Portal\\');
        if ($portalWidget) {
            self::assertTrue($widget::canView(), 'A Portal widget with an explicit external grant must execute its queries.');
        }

        if (! $widget::canView()) {
            self::markTestSkipped($widget . ' is not visible to this fixture; widget queries were not executed.');
        }

        if (is_a($widget, RequiresRecord::class, true)) {
            if ($this->runtimeTenant === null && str_starts_with($widget, 'Modules\\InCore\\')) {
                Livewire::test($widget)->assertForbidden();

                return;
            }
            $record = match ($widget) {
                TenantDetail::class => $this->phaseTenant('runtime-declared-widget-detail', ['crm']),
                AccountingRecordSummary::class, StatFinanceOverview::class => TestRecordSeeder::create(Account::class, ['type' => AccountTypeEnum::CashAccount]),
                TableTdsOverview::class => InsuranceCompany::query()->create(['name' => 'Runtime widget company', 'is_active' => true])->refresh(),
                TicketViewOverview::class => Ticket::query()
                    ->create([
                        'subject' => 'Runtime widget ticket',
                        'description' => 'Isolated record-widget fixture.',
                        'status' => 'open',
                        'priority' => 'medium',
                        'tenant_id' => $this->runtimeTenant?->getTenantKey(),
                        'created_by_type' => auth()->user()->getMorphClass(),
                        'created_by_id' => auth()->id(),
                    ]),
                default => InsuranceCompany::query()->create(['name' => 'Runtime widget company', 'is_active' => true])->refresh(),
            };
            $properties['record'] = $record;
        }
        $component = Livewire::test($widget, $properties)
            ->assertSuccessful()
            ->call('$refresh')
            ->assertSuccessful();
        if ($portalWidget) {
            $permission = app(ModulePermissionCatalogue::class)->surfacePermission($widget, 'widgets');
            self::assertNotNull($permission);
            auth()->user()->revokePermissionTo($permission);
            self::assertFalse($widget::canView());
            $component->call('$refresh')->assertForbidden();
        }
    }

    #[DataProvider('pages')]
    public function test_each_declared_standalone_page_mounts_or_enforces_its_access_rule(string $panel, string $page): void
    {
        $registered = $this->enterPanel($panel)->getPages();

        if (! in_array($page, $registered, true)) {
            self::markTestSkipped($page . ' is declared in permission metadata but not registered on panel ' . $panel . '; no page execution coverage claimed.');
        }

        if (! $page::canAccess()) {
            $this->get($page::getUrl(panel: $panel))->assertForbidden();

            return;
        }

        $properties = $page === TenantSetup::class
            ? ['record' => (string) $this->phaseTenant('runtime-tenant-setup', ['crm'])->getTenantKey()]
            : [];

        if ($page === CommissionGridVisualInspector::class) {
            Livewire::test($page)->assertNotFound();

            $filename = 'runtime-grid.csv';
            $path = 'commission-grid-samples/' . $filename;
            $contents = "Coverage,Percentage\nMotor,15%\n";
            Storage::fake('local')->put($path, $contents);
            $sample = CommissionGridSample::query()
                ->create([
                    'uploader_id' => auth('web')->id(),
                    'filename' => $filename,
                    'source_disk' => 'local',
                    'source_hash' => hash('sha256', $contents),
                    'source_path' => $path,
                    'status' => ImportStatus::ReadyForReview,
                ]);
            $this->partialMock(CommissionVisualInspector::class)->shouldReceive('suggestRegionsWithAi')->andReturnNull();

            Livewire::withQueryParams(['sample' => $sample->id])
                ->test($page)
                ->assertSuccessful()
                ->assertSet('sampleId', $sample->id)
                ->assertSee($filename);

            return;
        }

        if ($page === TenantWorkbookResults::class) {
            $tenant = $this->phaseTenant('runtime-workbook-results', ['motor']);
            $import = WorkbookImport::query()
                ->create([
                    'tenant_id' => (string) $tenant->getTenantKey(),
                    'actor_id' => (string) auth('web')->id(),
                    'status' => 'preview',
                    'original_path' => 'runtime/workbook-results.xlsx',
                    'source_hash' => hash('sha256', 'runtime workbook results'),
                    'modules' => ['incore'],
                    'total' => 1,
                ]);
            $row = $import->rows()->create([
                'worksheet' => 'Insurance Companies',
                'position' => 1,
                'row_number' => 2,
                'reference' => 'runtime-insurer',
                'data' => ['name' => 'Runtime Workbook Insurer'],
                'expected' => 'created',
                'status' => 'pending',
            ]);
            Livewire::test($page, ['import' => $import->id])
                ->assertSuccessful()
                ->assertSet('importId', $import->id)
                ->assertSee('Import summary')
                ->assertCanSeeTableRecords([$row])
                ->call('$refresh')
                ->assertSuccessful()
                ->assertCanSeeTableRecords([$row]);

            return;
        }

        Livewire::test($page, $properties)->assertSuccessful();
    }
}
