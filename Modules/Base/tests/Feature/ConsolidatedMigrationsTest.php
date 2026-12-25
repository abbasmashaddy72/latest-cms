<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Database\ModuleMigrationCatalog;
use Modules\IAM\Models\CentralUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class ConsolidatedMigrationsTest extends TestCase
{
    public static function teamModes(): array
    {
        return [[false], [true]];
    }

    public function test_fresh_central_and_tenant_catalogues_execute_on_disposable_mariadb(): void
    {
        if (getenv('INSURE360_RUN_MARIADB_SCHEMA_TEST') !== '1') {
            self::markTestSkipped('Requires the disposable insure360-schema-verification MariaDB container.');
        }

        $connection = [
            'driver' => 'mariadb',
            'host' => 'insure360-schema-verification',
            'port' => 3306,
            'database' => 'mysql',
            'username' => 'root',
            'password' => 'isolated-schema-fixture-only',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ];
        config(['database.connections.schema_audit_admin' => $connection]);
        $database = app('db')->connection('schema_audit_admin');
        $suffix = bin2hex(random_bytes(6));
        $names = ['central' => 'insure360_verify_central_' . $suffix, 'tenant' => 'insure360_verify_tenant_' . $suffix];

        foreach ($names as $context => $name) {
            $database->getSchemaBuilder()->createDatabase($name);
            config(['database.connections.schema_audit_' . $context => [...$connection, 'database' => $name]]);
        }
        config([
            'base.central_connection' => 'schema_audit_central',
            'tenancy.database.central_connection' => 'schema_audit_central',
            'base.geography_connection' => 'schema_audit_central',
        ]);
        $catalogue = app(ModuleMigrationCatalog::class);

        foreach ($names as $context => $name) {
            $target = 'schema_audit_' . $context;
            self::assertSame(0, Artisan::call('migrate', [
                '--database' => $target,
                '--path' => $catalogue->files($context),
                '--realpath' => true,
                '--force' => true,
                '--no-interaction' => true,
            ]), Artisan::output());
            $schema = app('db')->connection($target)->getSchemaBuilder();
            self::assertTrue($schema->hasTable('migrations'));
            self::assertTrue($schema->hasTable('users'));
            self::assertTrue($schema->hasColumn('accounts', 'deleted_at'));

            if ($context === 'central') {
                $this->assertCentralConsolidatedSchema($schema);
                self::assertFalse($schema->hasTable('motor_policies'));
                self::assertFalse($schema->hasTable('old_policies'));
                self::assertCount(2, $schema->getForeignKeys('architecture_scan_requests'));
            } else {
                foreach (['motor_policies', 'health_policies', 'life_policies', 'sme_policies'] as $table) {
                    self::assertTrue($schema->hasColumns($table, ['deleted_at', 'sub_agent_commission_sources']), $table);
                    self::assertTrue($schema->hasColumns($table, ['tds_configuration_id', 'tds_source']), $table);
                    self::assertNotEmpty($schema->getForeignKeys($table), $table);
                }
                self::assertTrue($schema->hasColumns('tds_configurations', [
                    'insurance_company_id',
                    'line_of_business',
                    'target_amount',
                    'tds_percentage',
                    'effective_start_date',
                    'effective_end_date',
                    'deleted_at',
                ]));
                self::assertCount(1, $schema->getForeignKeys('tds_configurations'));

                $historicalPolicies = $schema->getConnection()->table('old_policies');
                $policyId = $historicalPolicies->insertGetId([
                    'policy_number' => 'FRESH-HISTORICAL-001',
                    'discount_amount' => '-1234567890123.45',
                    'commission_percentage' => '12.3456',
                ]);
                $historical = $historicalPolicies->where('id', $policyId)->sole();
                self::assertNull($historical->line_of_business);
                self::assertSame('-1234567890123.45', $historical->discount_amount);
                self::assertSame('12.3456', $historical->commission_percentage);
            }

            $this->assertRepeatedMigrationDoesNotAlterSchema(app('db')->connection($target), [
                '--database' => $target,
                '--path' => $catalogue->files($context),
                '--realpath' => true,
                '--force' => true,
                '--no-interaction' => true,
            ]);

            self::assertSame(0, Artisan::call('migrate', [
                '--database' => $target,
                '--path' => $catalogue->files($context),
                '--realpath' => true,
                '--force' => true,
                '--no-interaction' => true,
            ]), Artisan::output());
        }

        foreach (array_reverse(array_keys($names)) as $context) {
            $target = 'schema_audit_' . $context;
            self::assertSame(0, Artisan::call('migrate:rollback', [
                '--database' => $target,
                '--path' => $catalogue->files($context),
                '--step' => app('db')
                    ->connection($target)
                    ->table('migrations')
                    ->count(),
                '--realpath' => true,
                '--force' => true,
                '--no-interaction' => true,
            ]), Artisan::output());
            self::assertFalse(app('db')->connection($target)->getSchemaBuilder()->hasTable('accounts'));
            self::assertFalse(app('db')->connection($target)->getSchemaBuilder()->hasTable('users'));
            self::assertFalse(app('db')->connection($target)->getSchemaBuilder()->hasTable('old_policies'));
        }
    }

    #[DataProvider('teamModes')]
    public function test_authorization_group_creates_and_drops_in_dependency_order(bool $teams): void
    {
        config(['permission.teams' => $teams, 'permission.testing' => false]);
        $migration = require base_path('Modules/IAM/database/migrations/2024_06_23_162323_create_authorization_tables.php');
        $migration->up();

        foreach (config('permission.table_names') as $table) {
            self::assertTrue(Schema::hasTable($table));
        }
        self::assertSame($teams, Schema::hasColumn('roles', config('permission.column_names.team_foreign_key')));
        self::assertCount(2, Schema::getForeignKeys('role_has_permissions'));
        $migration->down();

        foreach (config('permission.table_names') as $table) {
            self::assertFalse(Schema::hasTable($table));
        }
    }

    public function test_central_migrations_run_repeat_and_roll_back_cleanly(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]), Artisan::output());
        self::assertTrue(Schema::hasColumns('architecture_scan_requests', ['progress_stage', 'progress_percent', 'started_at']));
        self::assertTrue(Schema::hasColumns('demo_seed_records', ['model_type', 'fingerprint']));
        $this->assertCentralConsolidatedSchema(Schema::getFacadeRoot());
        $this->assertRepeatedMigrationDoesNotAlterSchema(Schema::getConnection(), ['--force' => true, '--no-interaction' => true]);
        $history = Schema::getConnection()
            ->table('migrations')
            ->orderBy('id')
            ->get()
            ->toJson();
        self::assertSame(0, Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]), Artisan::output());
        self::assertSame($history, Schema::getConnection()
            ->table('migrations')
            ->orderBy('id')
            ->get()
            ->toJson());

        self::assertTrue(Schema::hasColumns('users', ['theme_preferences', 'look_and_feel']));
        self::assertTrue(Schema::hasColumn('tickets', 'application_error'));
        self::assertTrue(Schema::hasColumn('activity_log', 'attribute_changes'));
        self::assertFalse(Schema::hasColumn('activity_log', 'batch_uuid'));
        $lookup = collect(Schema::getIndexes('issue_occurrences'))->firstWhere('name', 'issue_occurrences_request_lookup');
        self::assertSame(['request_key', 'developer_issue_id'], $lookup['columns']);
        self::assertCount(1, Schema::getForeignKeys('issue_occurrences'));
        self::assertCount(2, Schema::getForeignKeys('tickets'));

        self::assertSame(0, Artisan::call('migrate:rollback', [
            '--step' => Schema::getConnection()->table('migrations')->count(),
            '--force' => true,
            '--no-interaction' => true,
        ]), Artisan::output());
        self::assertFalse(Schema::hasTable('roles'));
        self::assertFalse(Schema::hasTable('demo_seed_runs'));
    }

    public function test_fresh_users_support_appearance_preferences_without_an_extension_migration(): void
    {
        self::assertSame(0, Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]), Artisan::output());
        self::assertTrue(Schema::hasColumns('users', ['theme_preferences', 'look_and_feel']));
        $user = TestRecordSeeder::create(CentralUser::class, ['name' => 'Fresh appearance user']);
        $identity = $user->only(['id', 'name', 'email', 'password']);
        self::assertNull($user->getAttribute('theme_preferences'));
        self::assertNull($user->getAttribute('look_and_feel'));
        $preferences = ['theme_key' => 'emerald', 'mode' => 'dark'];

        $user->forceFill(['theme_preferences' => $preferences, 'look_and_feel' => 'vellum'])->save();

        self::assertSame($identity, $user->fresh()->only(array_keys($identity)));
        self::assertSame($preferences, $user->fresh()->getAttribute('theme_preferences'));
        self::assertSame('vellum', $user->fresh()->getAttribute('look_and_feel'));
    }

    private function assertRepeatedMigrationDoesNotAlterSchema(Connection $connection, array $arguments): void
    {
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        try {
            self::assertSame(0, Artisan::call('migrate', $arguments), Artisan::output());
            foreach ($connection->getQueryLog() as $query) {
                self::assertDoesNotMatchRegularExpression('/^\s*(?:alter|create|drop|rename|update)\s/i', $query['query']);
            }
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }
    }

    private function assertCentralConsolidatedSchema(Builder $schema): void
    {
        self::assertTrue($schema->hasColumns('commission_grid_mappings', ['header_signature', 'header_fields']));
        self::assertTrue($schema->hasColumns('commission_grid_master_aliases', ['field', 'scope', 'import_aliases']));
        self::assertTrue($schema->hasColumn('insurance_companies', 'grid_company_code'));
        self::assertTrue($schema->hasColumn('tenants', 'insurance_grid_id'));
        self::assertTrue($schema->hasColumn('tenants', 'insurance_grid_key'));
        self::assertTrue($schema->hasColumn('tenants', 'insurance_grid_verified_at'));

        self::assertTrue($schema->hasColumns('credentials', ['kind', 'allowed_tenant_ids', 'password_fingerprint']));
        $columns = collect($schema->getColumns('credentials'))->keyBy('name');
        self::assertTrue($columns['actor_id']['nullable']);
        self::assertTrue($columns['expires_at']['nullable']);
        self::assertStringContainsString('service', $columns['kind']['default']);
        self::assertContains(['kind'], array_column($schema->getIndexes('credentials'), 'columns'));
        self::assertContains(['expires_at'], array_column($schema->getIndexes('credentials'), 'columns'));

        self::assertTrue($schema->hasColumns('reusable_sections', ['draft_payload', 'draft_revision', 'draft_publish_at']));
        self::assertContains(['draft_publish_at'], array_column($schema->getIndexes('reusable_sections'), 'columns'));

        self::assertTrue($schema->hasColumns('ai_gateway_attempts', [
            'generation_id',
            'charge_key',
            'cost_status',
            'attribution',
            'model_snapshot',
            'reconciliation_attempts',
        ]));
        self::assertContains(['charge_key'], array_column($schema->getIndexes('ai_gateway_attempts'), 'columns'));
    }
}
