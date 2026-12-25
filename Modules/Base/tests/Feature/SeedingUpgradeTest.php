<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Acct\Database\Seeders\Demo\AccountsSeeder;
use Modules\Base\Database\SeederRunner;
use RuntimeException;
use Tests\TestCase;

class SeedingUpgradeTest extends TestCase
{
    public function test_fresh_schema_retains_geographic_ids_without_cross_database_constraints(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));

        foreach (['tenants', 'tenant_branches'] as $table) {
            self::assertTrue(Schema::hasColumns($table, ['country_id', 'state_id', 'city_id']));
            self::assertEmpty(array_filter(Schema::getForeignKeys($table), fn (array $key): bool => in_array($key['foreign_table'], ['countries', 'states', 'cities'], true)));
        }
        self::assertContains('tenants', array_column(Schema::getForeignKeys('domains'), 'foreign_table'));
    }

    public function test_fresh_demo_schema_includes_ownership_and_metadata_without_incremental_migrations(): void
    {
        $this->trackingSchema();
        self::assertTrue(Schema::hasColumns('demo_seed_runs', ['requested_datasets', 'metadata']));
        self::assertTrue(Schema::hasColumns('demo_seed_records', ['model_type', 'fingerprint']));
        self::assertSame(0, DB::table('demo_seed_runs')->count());
        self::assertSame(0, DB::table('seed_log')->count());
    }

    public function test_system_history_records_success_skip_and_failure_independently_of_demo_history(): void
    {
        $this->trackingSchema();
        $runner = app(SeederRunner::class);
        $runner->run([UpgradeSuccessSeeder::class], config('database.default'));
        $runner->run([UpgradeSuccessSeeder::class], config('database.default'));

        try {
            $runner->run([UpgradeFailureSeeder::class], config('database.default'));
            self::fail('Failure was swallowed.');
        } catch (RuntimeException $exception) {
            self::assertSame('Expected upgrade fixture failure.', $exception->getMessage());
        }
        self::assertSame(['completed', 'skipped', 'failed'], DB::table('seed_log_runs')
            ->orderBy('id')
            ->pluck('status')
            ->all());
        self::assertSame(1, DB::table('seed_log')->count());
        self::assertSame(0, DB::table('demo_seed_runs')->count());
        self::assertSame('Expected upgrade fixture failure.', DB::table('seed_log_runs')->where('status', 'failed')->value('error'));

        try {
            $runner->run([AccountsSeeder::class], config('database.default'));
            self::fail('Demo seed accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Demo seeders cannot use system seed logging', $exception->getMessage());
        }
        self::assertSame(3, DB::table('seed_log_runs')->count());
    }

    private function trackingSchema(): void
    {
        foreach ([
            'Modules/Developer/database/migrations/2026_10_04_000061_create_seed_log_tables.php',
            'Modules/Tenant/database/migrations/2026_10_20_150000_create_demo_data_management_tables.php',
        ] as $path) {
            (require base_path($path))->up();
        }
    }
}

class UpgradeSuccessSeeder extends Seeder
{
    public function run(): void {}
}

class UpgradeFailureSeeder extends Seeder
{
    public function run(): void
    {
        throw new RuntimeException('Expected upgrade fixture failure.');
    }
}
