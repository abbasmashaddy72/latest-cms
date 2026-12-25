<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Modules\Base\Models\City;
use Modules\Base\Models\Country;
use Modules\Base\Models\State;
use Modules\Base\Settings\SettingCodec;
use Modules\Base\Settings\SettingDefinition;
use Modules\Base\Settings\Settings;
use Modules\Base\Settings\SettingsContext;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsRepository;
use Modules\Base\Settings\SettingsScope;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;
use Modules\Tenant\Services\TenantMigrationCatalog;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Stancl\Tenancy\Events\RevertedToCentralContext;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class FoundationSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        config(['activitylog.enabled' => false]);
    }

    #[Group('geography-full')]
    public function test_complete_shipped_sqlite_snapshot_is_readable_without_importing_it(): void
    {
        $path = module_path('Base', 'database/geography/world.sqlite3');
        $pdo = new PDO('sqlite:' . $path, null, null, [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
        self::assertGreaterThan(200, (int) $pdo->query('select count(*) from countries')->fetchColumn());
        self::assertGreaterThan(4000, (int) $pdo->query('select count(*) from states')->fetchColumn());
        self::assertGreaterThan(100000, (int) $pdo->query('select count(*) from cities')->fetchColumn());
        self::assertSame('ok', $pdo->query('PRAGMA quick_check')->fetchColumn());
    }

    public function test_disposable_central_and_two_tenant_installs_reuse_the_actual_catalogue(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $files = app(TenantMigrationCatalog::class)->files();
        self::assertNotEmpty($files);
        self::assertNotContains('2026_10_12_150001_create_dashboard_global_layouts_table.php', array_map('basename', $files));
        self::assertSame(count($files), count(array_unique(array_map('basename', $files))));
        $tables = [];

        foreach ([
            'a',
            'b',
        ] as $tenant) {
            $name = 'foundation_tenant_' . $tenant;
            config([
                'database.connections.' . $name => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ],
            ]);
            self::assertSame(0, Artisan::call('migrate', [
                '--database' => $name,
                '--path' => $files,
                '--realpath' => true,
                '--force' => true,
            ]));
            $schema = Schema::connection($name);
            self::assertFalse($schema->hasTable('dashboard_global_layouts'));

            foreach ([
                'settings',
                'locations',
                'dynamic_attributes',
                'activity_log',
                'users',
                'permissions',
            ] as $table) {
                self::assertTrue($schema->hasTable($table), $name . ':' . $table);
            }
            self::assertFalse($schema->hasTable('tenants'));
            self::assertFalse($schema->hasTable('countries'));
            $tables[$tenant] = array_column($schema->getTables(), 'name');
            sort($tables[$tenant]);
            DB::connection($name)
                ->table('settings')
                ->insert([
                    'group' => 'fixture',
                    'key' => 'tenant',
                    'value' => json_encode($tenant),
                    'type' => 'string',
                ]);
            self::assertSame(0, Artisan::call('migrate', [
                '--database' => $name,
                '--path' => $files,
                '--realpath' => true,
                '--force' => true,
            ]));
            self::assertSame(1, DB::connection($name)->table('settings')->count());
        }
        self::assertSame($tables['a'], $tables['b']);
        self::assertSame(0, DB::connection('sqlite')->table('settings')->count());
        self::assertSame('"a"', DB::connection('foundation_tenant_a')->table('settings')->value('value'));
        self::assertSame('"b"', DB::connection('foundation_tenant_b')->table('settings')->value('value'));
        $evidence = [
            'driver' => 'sqlite',
            'central_table_count' => count(Schema::connection('sqlite')->getTables()),
            'tenant_a_table_count' => count($tables['a']),
            'tenant_b_table_count' => count($tables['b']),
            'tenant_catalogue_file_count' => count($files),
            'same_schema_source_files' => true,
            'distinct_data_verified' => true,
            'live_upgrade_claimed' => false,
        ];
        File::ensureDirectoryExists(storage_path('generated/evidence/phase-01'));
        file_put_contents(storage_path('generated/evidence/phase-01/fresh-schema-results.json'), json_encode($evidence, JSON_PRETTY_PRINT) . "\n");
    }

    public function test_geography_rejects_orphans_cross_country_states_and_restricted_parent_deletion(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $a = TestRecordSeeder::create(Country::class, [
            'id' => 101,
            'iso2' => 'IN',
            'region_id' => null,
            'subregion_id' => null,
        ]);
        $b = TestRecordSeeder::create(Country::class, [
            'id' => 102,
            'iso2' => 'US',
            'region_id' => null,
            'subregion_id' => null,
        ]);
        $state = TestRecordSeeder::create(State::class, [
            'id' => 501,
            'country_id' => $a->id,
        ]);
        $city = TestRecordSeeder::create(City::class, [
            'id' => 601,
            'state_id' => $state->id,
            'country_id' => $a->id,
        ]);
        self::assertSame($a->id, $city->state->country_id);
        $rejected = 0;

        foreach ([
            fn () => TestRecordSeeder::create(State::class, ['country_id' => 999999]),
            fn () => TestRecordSeeder::create(City::class, [
                'country_id' => $b->id,
                'state_id' => $state->id,
            ]),
            // Verify the underlying FK, independently of the model-level
            // historical-record deletion guard.
            fn () => DB::connection('geography_fixture')
                ->table('countries')
                ->where('id', $a->id)
                ->delete(),
        ] as $operation) {
            try {
                $operation();
                self::fail('Invalid geographic relation was accepted.');
            } catch (QueryException) {
                $rejected++;
            }
        }
        self::assertSame(3, $rejected);

        try {
            $a->delete();
            self::fail('Geographic historical records must not be deleted through the model.');
        } catch (LogicException) {
            // Model-level retention is intentional; the direct FK was checked above.
        }
        self::assertSame(2, Country::count());
        self::assertSame(1, State::count());
        self::assertSame(1, City::count());
        $foreign = DB::connection('geography_fixture')->select("PRAGMA foreign_key_list('cities')");
        self::assertGreaterThanOrEqual(4, count($foreign));

        foreach ($foreign as $constraint) {
            self::assertSame('RESTRICT', $constraint->on_delete);
        }
    }

    public function test_actual_context_restores_central_a_b_central_and_failed_nested_settings_save(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));

        foreach ([
            'a',
            'b',
        ] as $key) {
            config([
                'database.connections.settings_' . $key => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ],
            ]);
            self::assertSame(0, Artisan::call('migrate', [
                '--database' => 'settings_' . $key,
                '--path' => [module_path('Base', 'database/migrations/2026_10_04_000063_create_settings_table.php')],
                '--realpath' => true,
                '--force' => true,
            ]));
        }
        // Exercise the real context wrapper while isolating database/mail/runtime bootstrappers.
        config(['tenancy.bootstrappers' => []]);
        Event::forget(TenancyBootstrapped::class);
        Event::forget(RevertedToCentralContext::class);
        $resolver = new class implements SettingsContextResolver
        {
            public function resolve(SettingsScope $scope): SettingsContext
            {
                if ($scope !== SettingsScope::Central && tenancy()->initialized) {
                    $key = (string) tenant()->getTenantKey();

                    return new SettingsContext('settings_' . $key, 'tenant', $key);
                }

                return new SettingsContext('sqlite', 'central');
            }
        };
        $this->app->instance(SettingsContextResolver::class, $resolver);
        $a = new Tenant(['id' => 'a']);
        $b = new Tenant(['id' => 'b']);
        $this->settings()
            ->fill([
                'label' => 'central',
                'password' => 'central-secret',
            ])->save();
        $contexts = app(TenantContext::class);
        $contexts->run($a, function () use ($contexts, $b): void {
            self::assertSame('a', app(TenantContext::class)->id());
            $this->settings()
                ->fill([
                    'label' => 'tenant-a',
                    'password' => 'a-secret',
                ])->save();
            $contexts->run($b, function (): void {
                self::assertSame('default', $this->settings()->label);
                $this->settings()
                    ->fill([
                        'label' => 'tenant-b',
                        'password' => 'b-secret',
                    ])->save();
            });
            self::assertThat(app(TenantContext::class)->id(), self::identicalTo('a'));
            self::assertSame('tenant-a', $this->settings()->label);

            try {
                $contexts->run($b, function (): void {
                    $connection = DB::connection('settings_b');
                    $connection->transaction(function (): void {
                        $this->settings()->fill(['label' => 'uncommitted'])->save();

                        throw new RuntimeException('Fixture rollback.');
                    });
                });
                self::fail('Expected rollback exception.');
            } catch (RuntimeException $exception) {
                self::assertSame('Fixture rollback.', $exception->getMessage());
            }
            self::assertSame('a', app(TenantContext::class)->id());
            self::assertSame('tenant-a', $this->settings()->label);
        });
        self::assertFalse(tenancy()->initialized);
        self::assertSame('central', $this->settings()->label);
        $contexts->run($b, fn () => self::assertSame('tenant-b', $this->settings()->label));
        self::assertFalse(tenancy()->initialized);

        foreach ([
            'sqlite' => 'central-secret',
            'settings_a' => 'a-secret',
            'settings_b' => 'b-secret',
        ] as $connection => $secret) {
            self::assertStringNotContainsString($secret, DB::connection($connection)
                ->table('settings')
                ->where('group', 'foundation_fixture')
                ->where('key', 'password')
                ->value('value'));
        }
    }

    /**
     * @return Settings&object{label: string, password: string}
     */
    private function settings(): Settings
    {
        return new class(app(SettingsRepository::class), app(SettingsContextResolver::class), app(SettingCodec::class)) extends Settings
        {
            public string $label = 'default';

            public string $password = '';

            public static function group(): string
            {
                return 'foundation_fixture';
            }

            public static function definitions(): array
            {
                return [SettingDefinition::make('password')->secret()];
            }
        };
    }
}
