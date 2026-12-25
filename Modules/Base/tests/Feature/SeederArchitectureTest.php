<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use FilesystemIterator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Contracts\DemonstrationSeeder;
use Modules\Base\Database\ModuleMigrationCatalog;
use Modules\Base\Support\ImportAliases;
use Modules\InCore\Models\Central\BrokerCompany;
use Modules\InCore\Models\Central\InsuranceCompany;
use Modules\InMotor\Models\Central\VehicleMake;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class SeederArchitectureTest extends TestCase
{
    public function test_application_models_and_test_data_have_no_eloquent_factory_dependencies(): void
    {
        $directories = [base_path('app/Models'), base_path('tests')];
        $factoryDirectories = [database_path('factories')];

        foreach (glob(base_path('Modules/*'), GLOB_ONLYDIR) as $module) {
            $factoryDirectories[] = $module . '/database/factories';

            foreach (['app/Models', 'tests'] as $relative) {
                $directories[] = $module . '/' . $relative;
            }
        }

        foreach ($factoryDirectories as $directory) {
            // Empty directories are not tracked by Git and can remain after a
            // source-only installer; verify executable factory files, not folders.
            if (is_dir($directory)) {
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                    self::assertNotSame('php', $file->getExtension(), $file->getPathname());
                }
            }
        }

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $source = file_get_contents($file->getPathname());
                self::assertDoesNotMatchRegularExpression('/use\s+(?:[\\\\\w]*\\\\)?HasFactory\s*;|function\s+newFactory\s*\(|::factory\s*\(/', $source, $file->getPathname());
            }
        }
    }

    public function test_fresh_central_schema_has_separate_system_and_demo_history_without_world_tables(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());

        foreach ([
            'tenants',
            'tenant_branches',
            'seed_log',
            'seed_log_runs',
            'demo_seed_runs',
            'demo_seed_records',
            'demo_seed_locks',
        ] as $table) {
            self::assertTrue(Schema::hasTable($table), $table);
        }

        foreach (['countries', 'states', 'cities'] as $table) {
            self::assertFalse(Schema::hasTable($table));
        }

        foreach (['tenants', 'tenant_branches'] as $table) {
            self::assertContains('country_id', Schema::getColumnListing($table));
            self::assertEmpty(array_filter(Schema::getForeignKeys($table), fn (array $key): bool => in_array($key['foreign_table'], ['countries', 'states', 'cities'], true)));
        }
    }

    public function test_fresh_central_system_seeding_is_idempotent_and_does_not_generate_demo_business_data(): void
    {
        self::assertSame(0, Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]), Artisan::output());
        $insurer = ImportAliases::resolve(InsuranceCompany::query()->where('is_active', true), 'BAJAJ');
        self::assertSame('Bajaj General Insurance Limited', $insurer?->name);
        self::assertContains('Bajaj Allianz General Insurance', $insurer->import_aliases);
        self::assertSame('Marsh India Insurance Brokers Private Limited', ImportAliases::resolve(BrokerCompany::query()->where('is_active', true), 'Marsh')?->name);

        $kshema = ImportAliases::resolve(InsuranceCompany::query(), 'Kshema');
        self::assertNotNull($kshema);
        self::assertSame(['motor', 'sme', 'health'], $kshema->line_of_businesses->map(fn ($line): string => $line->value)
            ->all());
        foreach (['ECGC' => 'ECGC Limited', 'AIC' => 'Agriculture Insurance Company of India'] as $alias => $name) {
            $specialist = ImportAliases::resolve(InsuranceCompany::query(), $alias);
            self::assertSame($name, $specialist?->name);
            self::assertSame(['sme'], $specialist->line_of_businesses->map(fn ($line): string => $line->value)
                ->all());
        }
        self::assertSame('Kiwi General Insurance Limited', ImportAliases::resolve(InsuranceCompany::lineOfBusinessName('motor'), 'Kiwi Insurance')?->name);
        self::assertSame('Prudential HCL Health Insurance Limited', ImportAliases::resolve(InsuranceCompany::lineOfBusinessName('health'), 'Prudential HCL Health')?->name);
        self::assertSame([], ImportAliases::resolve(InsuranceCompany::query(), 'ProTec General')?->line_of_businesses->all());
        self::assertFalse(ImportAliases::resolve(InsuranceCompany::query(), 'Reliance Health Insurance')?->is_active);
        self::assertSame(4, BrokerCompany::where('description', 'Reinsurance Broker')->where('is_active', true)->count());
        self::assertSame(0, BrokerCompany::lineOfBusinessName('life')->where('description', 'Reinsurance Broker')->count());

        self::assertSame('Tata Motors', ImportAliases::resolve(VehicleMake::query(), 'Tata')?->name);
        self::assertSame('Tata Motors', ImportAliases::resolve(VehicleMake::query(), 'Tata Motor')?->name);
        self::assertSame('Toyota', ImportAliases::resolve(VehicleMake::query(), 'TKM')?->name);
        $pages = DB::table('pages')->count();
        $checkpoints = DB::table('seed_log')->count();
        self::assertGreaterThanOrEqual(6, $pages);
        self::assertGreaterThan(0, $checkpoints);

        foreach (['tenants', 'demo_seed_runs', 'demo_seed_records', 'tickets', 'ai_credit_transactions'] as $table) {
            self::assertSame(0, DB::table($table)->count(), $table);
        }
        self::assertSame(0, Artisan::call('db:seed', ['--force' => true]), Artisan::output());
        self::assertSame($pages, DB::table('pages')->count());
        self::assertSame($checkpoints, DB::table('seed_log')->count());
    }

    public function test_migration_catalogues_enforce_central_and_tenant_ownership(): void
    {
        $catalog = app(ModuleMigrationCatalog::class);

        foreach ($catalog->files('central') as $file) {
            self::assertNotSame('tenant', $catalog->ownership($file), $file);
        }

        foreach ($catalog->files('tenant') as $file) {
            self::assertNotSame('central', $catalog->ownership($file), $file);
        }
    }

    public function test_seeders_have_no_factory_calls_and_demo_seeders_have_their_own_marker(): void
    {
        foreach (glob(base_path('Modules/*/database/seeders'), GLOB_ONLYDIR) as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $source = file_get_contents($file->getPathname());
                self::assertDoesNotMatchRegularExpression('/(?:\:\:|->)factory\s*\(/', $source, $file->getPathname());

                if (! str_contains($file->getPathname(), '/Demo/')) {
                    continue;
                }
                preg_match('/namespace\s+([^;]+);/', $source, $namespace);
                preg_match('/class\s+(\w+)/', $source, $class);
                $name = $namespace[1] . '\\' . $class[1];
                self::assertTrue(is_subclass_of($name, DemonstrationSeeder::class), $name);
            }
        }
    }
}
