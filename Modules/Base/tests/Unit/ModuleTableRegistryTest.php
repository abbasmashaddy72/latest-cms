<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Modules\Base\Database\ModulePostgresBuilder;
use Modules\Base\Database\ModulePostgresConnection;
use Modules\Base\Database\ModuleTable;
use Tests\TestCase;

class ModuleTableRegistryTest extends TestCase
{
    public function test_table_ownership_is_unique_and_postgres_scopes_the_correct_module(): void
    {
        $tables = config('module_tables.tables');

        self::assertSame('developer', $tables['issue_events']);
        self::assertSame('developer', $tables['issue_analyses']);
        self::assertSame('iam', $tables['users']);
        self::assertSame('inmotor', $tables['motor_policies']);
        self::assertSame('base', $tables['countries']);
        self::assertSame('filament', $tables['dashboard_global_layouts']);
        self::assertSame('tenant', $tables['tenant_feature_states']);
        self::assertSame('public', $tables['jobs']);
        self::assertSame('developer.issue_events', ModuleTable::forPostgres('issue_events'));
        self::assertSame('iam.users', ModuleTable::forPostgres('users'));
        self::assertSame('filament.dashboard_global_layouts', ModuleTable::forPostgres('dashboard_global_layouts'));
        self::assertSame('tenant.tenant_feature_states', ModuleTable::forPostgres('tenant_feature_states'));
        self::assertSame('unknown_table', ModuleTable::forPostgres('unknown_table'));
        self::assertSame('developer.issues', ModuleTable::forPostgres('developer.issues'));
        self::assertCount(count(array_unique(array_keys($tables))), $tables);
    }

    public function test_runtime_pgsql_connection_uses_module_aware_schema_builder_without_connecting(): void
    {
        config(['database.connections.module_schema_stub' => [
            'driver' => 'pgsql',
            'host' => 'localhost',
            'port' => 5432,
            'database' => 'not_connected',
            'username' => 'not_connected',
            'password' => 'not_connected',
            'prefix' => '',
            'search_path' => implode(',', ModuleTable::schemas()),
        ]]);

        try {
            $connection = DB::connection('module_schema_stub');
            self::assertInstanceOf(ModulePostgresConnection::class, $connection);
            self::assertSame('developer.issue_events', ModuleTable::name('issue_events', connection: 'module_schema_stub'));
            self::assertInstanceOf(ModulePostgresBuilder::class, $connection->getSchemaBuilder());
            self::assertSame(['developer', 'issue_events'], $connection->getSchemaBuilder()->parseSchemaAndTable('issue_events'));
            self::assertSame(['iam', 'users'], $connection->getSchemaBuilder()->parseSchemaAndTable('users'));
        } finally {
            DB::purge('module_schema_stub');
        }
    }

    public function test_sqlite_keeps_flat_table_names(): void
    {
        self::assertSame('issue_events', ModuleTable::name('issue_events', 'developer', 'sqlite'));
        self::assertSame('motor_policies', ModuleTable::name('motor_policies', 'inmotor', 'sqlite'));
    }

    public function test_mysql_table_metadata_is_only_added_for_mysql_family(): void
    {
        $connection = DB::connection();
        $connection->getSchemaBuilder(); // Initialize Laravel's schema grammar without opening a database connection.
        $table = new Blueprint($connection, 'example_table');
        ModuleTable::comment($table, 'base');
        self::assertSame([], $table->getCommands()); // SQLite testing uses no table comments.
    }
}
