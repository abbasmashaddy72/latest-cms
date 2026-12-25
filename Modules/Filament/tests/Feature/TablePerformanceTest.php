<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Actions\BulkAction;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\Summarizers\Count;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class TablePerformanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $this->withoutVite();
        Schema::create('table_performance_rows', function (Blueprint $table): void {
            $table->id();
            $table->string('label');
            $table->string('kind');
            $table->unsignedInteger('context_id')->index();
            $table->timestamps();
        });
        DB::table('table_performance_rows')->insert([
            [
                'label' => 'First',
                'kind' => 'a',
                'context_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'label' => 'Second',
                'kind' => 'b',
                'context_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'label' => 'Foreign',
                'kind' => 'a',
                'context_id' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public static function benchmarkSizes(): array
    {
        return array_map(fn (int $size): array => [$size], [25, 100, 1000, 10000, 100000, 1000000]);
    }

    public function test_table_setup_avoids_the_global_offset_probe_and_overridden_sort_lookup(): void
    {
        $connection = DB::connection();
        $connection->enableQueryLog();
        config(['filament-infrastructure.table_performance.enabled' => false]);
        Table::make(new TablePerformanceList)->query(TablePerformanceRow::query());
        $legacy = $connection->getQueryLog();
        self::assertNotEmpty(array_filter($legacy, fn (array $query): bool => str_contains(strtolower($query['query']), 'offset 10000')));

        $connection->flushQueryLog();
        config(['filament-infrastructure.table_performance.enabled' => true]);
        $table = Table::make(new TablePerformanceList)->query(TablePerformanceRow::query());
        self::assertCount(0, $connection->getQueryLog());
        self::assertSame('id', $table->defaultSort('id')->getDefaultSort(TablePerformanceRow::query(), 'desc'));
        self::assertCount(0, $connection->getQueryLog());
        $defaultTable = Table::make(new TablePerformanceList)->query(TablePerformanceRow::query());
        self::assertSame('created_at', $defaultTable->getDefaultSort(TablePerformanceRow::query(), 'desc'));
        $connection->disableQueryLog();
    }

    public function test_page_limits_and_native_search_filter_sort_and_edit_keep_the_query_scope(): void
    {
        $page = Livewire::test(TablePerformanceTable::class)
            ->assertCanSeeTableRecords(TablePerformanceRow::where('context_id', 1)->get())
            ->assertCanNotSeeTableRecords(TablePerformanceRow::where('context_id', 2)->get());
        $page->set('tableRecordsPerPage', 'all');
        self::assertSame(10, $page->instance()->getTableRecordsPerPage());
        $page->searchTable('Second')->assertCountTableRecords(1)
            ->searchTable('')->filterTable('kind', 'a')->assertCountTableRecords(1)
            ->removeTableFilter('kind')->sortTable('label', 'desc')->assertCountTableRecords(2);
        $page->callTableAction('edit', TablePerformanceRow::findOrFail(1), data: ['label' => 'Edited'])
            ->assertHasNoFormErrors();
        self::assertSame('Edited', TablePerformanceRow::findOrFail(1)->label);
    }

    public function test_sort_metadata_is_independent_for_different_connections(): void
    {
        config(['database.connections.table_sort_other' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        Schema::connection('table_sort_other')->create('table_performance_rows', fn (Blueprint $table) => $table->id());

        $table = Table::make(new TablePerformanceList);
        $other = TablePerformanceRow::on('table_sort_other');

        self::assertSame('created_at', $table->getDefaultSort(TablePerformanceRow::query(), 'desc'));
        self::assertSame('id', $table->getDefaultSort($other, 'desc'));
        self::assertSame('created_at', $table->getDefaultSort(TablePerformanceRow::query(), 'desc'));
    }

    public function test_default_sort_remains_available_when_the_cache_store_fails(): void
    {
        Exceptions::fake();
        Cache::shouldReceive('memo')->once()->andThrow(new RuntimeException('Cache unavailable'));

        $table = Table::make(new TablePerformanceList);

        self::assertSame('created_at', $table->getDefaultSort(TablePerformanceRow::query(), 'desc'));
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_panel_and_component_exclusions_and_explicit_loading_are_supported(): void
    {
        foreach (Filament::getPanels() as $panel) {
            Filament::setCurrentPanel($panel);
            self::assertTrue(Table::make(new TablePerformanceTable)->enforcesPaginationPageOptions(), $panel->getId());
        }
        Filament::setCurrentPanel(Filament::getPanel('central'));

        config(['filament-infrastructure.table_performance.panels' => ['insure360']]);
        self::assertFalse(Table::make(new TablePerformanceTable)->enforcesPaginationPageOptions());
        config([
            'filament-infrastructure.table_performance.panels' => [],
            'filament-infrastructure.table_performance.tables' => [TablePerformanceTable::class => false],
        ]);
        self::assertFalse(Table::make(new TablePerformanceTable)->enforcesPaginationPageOptions());
        config(['filament-infrastructure.table_performance.tables' => [TablePerformanceTable::class => ['lazy_loaded' => true]]]);
        $table = Table::make(new TablePerformanceTable);
        self::assertTrue($table->isLazyLoaded());
        self::assertSame(PaginationMode::Default, $table->getPaginationMode());
    }

    public function test_opt_in_simple_pagination_has_native_fallback_for_complex_tables(): void
    {
        config(['filament-infrastructure.table_performance.tables' => [TablePerformanceTable::class => ['simple_pagination' => true]]]);
        $make = fn (): Table => Table::make(new TablePerformanceTable)
            ->query(TablePerformanceRow::query())
            ->columns([TextColumn::make('label')]);
        self::assertSame(PaginationMode::Simple, $make()->getPaginationMode());
        self::assertSame(PaginationMode::Default, $make()->groups(['kind'])->getPaginationMode());
        self::assertSame(PaginationMode::Default, $make()->toolbarActions([BulkAction::make('export')])->getPaginationMode());
        self::assertSame(PaginationMode::Default, $make()->columns([TextColumn::make('label')->summarize(Count::make())])->getPaginationMode());
        self::assertSame(PaginationMode::Default, $make()->reorderable('id')->getPaginationMode());
        self::assertSame(PaginationMode::Default, $make()->paginated(false)->getPaginationMode());
        self::assertSame(PaginationMode::Default, $make()->paginationPageOptions([10, 'all'])->getPaginationMode());
        self::assertSame(PaginationMode::Default, $make()->content(view('filament-infrastructure::tests.table'))->getPaginationMode());
        self::assertSame(PaginationMode::Default, $make()->query(null)->records(fn (): array => [])->getPaginationMode());
    }

    #[DataProvider('benchmarkSizes')]
    public function test_bounded_native_rendering_and_simple_pagination_on_synthetic_datasets(int $rows): void
    {
        DB::table('table_performance_rows')->delete();
        DB::statement("WITH RECURSIVE sequence(value) AS (SELECT 1 UNION ALL SELECT value + 1 FROM sequence WHERE value < ?)
            INSERT INTO table_performance_rows (id, label, kind, context_id, created_at, updated_at)
            SELECT value, 'Synthetic ' || value, 'a', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00' FROM sequence", [$rows]);
        $connection = DB::connection();
        $connection->enableQueryLog();
        $samples = [];
        $setup = [];
        $expected = range(1, 10);

        foreach (['native', 'simple'] as $mode) {
            config([
                'filament-infrastructure.table_performance.enabled' => $mode === 'simple',
                'filament-infrastructure.table_performance.tables' => [TablePerformanceTable::class => ['simple_pagination' => true]],
            ]);

            $connection->flushQueryLog();
            $start = hrtime(true);
            Table::make(new TablePerformanceList)->query(TablePerformanceRow::query());
            $setup[$mode] = ['ms' => round((hrtime(true) - $start) / 1e6, 3), 'queries' => count($connection->getQueryLog())];

            for ($sample = 0; $sample < 5; $sample++) {
                $connection->flushQueryLog();
                $start = hrtime(true);
                $page = Livewire::test(TablePerformanceTable::class);
                $elapsed = (hrtime(true) - $start) / 1e6;
                $records = $page->instance()->getTableRecords();
                self::assertSame($expected, $records->getCollection()->modelKeys());
                $queries = $connection->getQueryLog();
                $samples[$mode][] = [
                    'ms' => round($elapsed, 3),
                    'queries' => count($queries),
                    'sql_ms' => round(array_sum(array_column($queries, 'time')), 3),
                    'html_bytes' => strlen($page->html()),
                ];
            }

            $page->call('setPage', 2, $page->instance()->getTablePaginationPageName());
            self::assertSame(range(11, 20), $page->instance()->getTableRecords()->getCollection()->modelKeys());
        }
        $connection->disableQueryLog();

        $directory = getenv('INSURE360_TEST_PROFILE_DIRECTORY');
        if (! is_string($directory) || $directory === '') {
            return;
        }

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        file_put_contents($directory . '/table-benchmark-' . getmypid() . '.jsonl', json_encode([
            'rows' => $rows,
            'page_rows' => 10,
            'setup' => $setup,
            'samples' => $samples,
            'peak_bytes' => memory_get_peak_usage(true),
        ], JSON_THROW_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX);
    }
}

class TablePerformanceRow extends Model
{
    protected $fillable = ['label'];
}

class TablePerformanceResource extends Resource
{
    protected static ?string $model = TablePerformanceRow::class;
}

class TablePerformanceList extends ListRecords
{
    protected static string $resource = TablePerformanceResource::class;
}

class TablePerformanceTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return $table->query(TablePerformanceRow::where('context_id', 1))
            ->columns([
                TextColumn::make('label')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('kind'),
            ])
            ->filters([SelectFilter::make('kind')
                ->options([
                    'a' => 'A',
                    'b' => 'B',
                ])])
            ->recordActions([EditAction::make()->schema([TextInput::make('label')->required()])])
            ->defaultSort('id');
    }

    public function render(): View
    {
        return view('filament-infrastructure::tests.table');
    }
}
