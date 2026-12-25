<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Asmit\ResizedColumn\HasResizableColumn;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Maatwebsite\Excel\Excel;
use Modules\Base\Excel\Sheets\BaseSheet;
use Modules\Base\Geography\GeographyHierarchy;
use Modules\Base\Models\BaseModel;
use Modules\Base\Models\City;
use Modules\Base\Models\Country;
use Modules\Base\Support\MoneyHelpers;
use Modules\Base\Traits\HasDateRangeParser;
use Modules\Base\Traits\HasDynamicAttributes;
use Modules\Filament\Models\SavedTableFilter;
use OverflowException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class BaseInfrastructureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['activitylog.enabled' => false]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }

    public function test_geographic_relationships_and_factories_keep_country_consistent(): void
    {
        $city = TestRecordSeeder::create(City::class, []);
        self::assertSame($city->country_id, $city->state->country_id);
        self::assertSame($city->id, $city->country->cities->first()->id);
        self::assertSame($city->state_id, $city->country->states->first()->id);
    }

    public function test_shared_geography_validation_preserves_reference_ids_without_local_tables(): void
    {
        $city = TestRecordSeeder::create(City::class, []);
        app(GeographyHierarchy::class)->validate($city->country_id, $city->state_id, $city->id);
        self::assertFalse(Schema::hasTable('countries'));
        self::assertNotNull($city->fresh());
    }

    public function test_geography_command_validates_instead_of_importing_or_replacing_rows(): void
    {
        $country = TestRecordSeeder::create(Country::class, ['name' => 'Fixture country']);
        self::assertSame(0, Artisan::call('base:geography:init', ['--seed' => true]));
        self::assertSame(0, Artisan::call('base:geography:init'));
        self::assertSame('Fixture country', $country->fresh()->name);
        self::assertSame(1, Country::count());
    }

    public function test_dynamic_persistence_has_no_filament_dependency_and_round_trips_json(): void
    {
        DB::statement('create table dynamic_test_records (id integer primary key)');
        DB::table('dynamic_test_records')
            ->insert(['id' => 1]);
        $record = new class extends Model
        {
            use HasDynamicAttributes;

            protected $table = 'dynamic_test_records';

            public $timestamps = false;
        };
        $record->setAttribute('id', 1);
        $record->exists = true;
        $record->attributeValues()->create([
            'attributes' => [
                'name' => 'Example',
                'nested' => ['enabled' => true],
            ],
        ]);
        self::assertSame('Example', $record->attributeValues->getAttribute('attributes')['name']);
        self::assertSame($record->getAttribute('id'), $record->attributeValues->valuable->getAttribute('id'));
    }

    public function test_saved_filters_round_trip_and_resizable_package_is_available(): void
    {
        DB::table('users')
            ->insert([
                'id' => 1,
                'name' => 'Test',
                'email' => 'test@example.test',
                'password' => 'unused',
            ]);
        $filter = SavedTableFilter::create([
            'user_id' => 1,
            'table_name' => 'ExampleTable',
            'name' => 'Mine',
            'filters' => ['active' => ['value' => true]],
            'is_shared' => false,
        ]);
        self::assertTrue($filter->fresh()->filters['active']['value']);
        self::assertTrue(trait_exists(HasResizableColumn::class));
    }

    public function test_money_uses_minor_units_and_rejects_excess_precision(): void
    {
        self::assertSame('0.30', MoneyHelpers::add('0.10', '0.20'));
        self::assertSame('-1.05', MoneyHelpers::subtract('1.00', '2.05'));
        self::assertSame('-0.05', MoneyHelpers::fromMinor(-5));
        $this->expectException(InvalidArgumentException::class);
        MoneyHelpers::toMinor('1.001');
    }

    public function test_generic_excel_export_preserves_values_and_blocks_formula_interpretation(): void
    {
        $sheet = new class('Example', collect([['Alice', '12.30'], ['=HYPERLINK("http://example.test")', '0.10']]), ['Name', 'Amount']) extends BaseSheet {};
        $bytes = \Maatwebsite\Excel\Facades\Excel::raw($sheet, Excel::XLSX);
        $file = tempnam(sys_get_temp_dir(), 'excel_test_');
        file_put_contents($file, $bytes);

        try {
            $workbook = IOFactory::load($file);
            $data = $workbook->getActiveSheet();
            self::assertSame('Name', $data->getCell('A1')->getValue());
            self::assertSame('Alice', $data->getCell('A2')->getValue());
            self::assertSame('s', $data->getCell('A3')->getDataType());
            self::assertSame('Example', $data->getTitle());
        } finally {
            unlink($file);
        }
    }

    public function test_date_range_parser_does_not_mutate_input_carbon_dates(): void
    {
        $parser = new class
        {
            use HasDateRangeParser;

            public function parse(array $range): array
            {
                return $this->parseDateRange($range);
            }
        };
        $start = Carbon::parse('2026-01-01 10:00:00');
        $end = Carbon::parse('2026-01-02 12:00:00');
        $parser->parse([
            $start,
            $end,
        ]);
        self::assertSame(10, $start->hour);
        self::assertSame(12, $end->hour);
    }

    public function test_money_overflow_is_explicit_instead_of_losing_precision(): void
    {
        self::assertSame(PHP_INT_MAX, MoneyHelpers::toMinor('92233720368547758.07'));
        $this->expectException(OverflowException::class);
        MoneyHelpers::add('92233720368547758.07', '0.01');
    }

    public function test_failed_saved_hook_rolls_back_the_record_and_related_writes(): void
    {
        DB::statement('create table lifecycle_test_records (id integer primary key, name text)');
        $model = new class extends BaseModel
        {
            protected $table = 'lifecycle_test_records';

            protected $fillable = ['name'];

            public $timestamps = false;

            protected function performAfterSave(): void
            {
                DB::table('lifecycle_test_records')
                    ->insert(['name' => 'Related']);

                throw new RuntimeException('Simulated hook failure');
            }
        };

        try {
            $model->fill(['name' => 'Parent'])->save();
            self::fail('The hook did not fail.');
        } catch (RuntimeException $exception) {
            self::assertSame('Simulated hook failure', $exception->getMessage());
        }
        self::assertSame(0, DB::table('lifecycle_test_records')->count());
    }
}
