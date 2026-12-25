<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Base\Database\ModulePostgresBuilder;
use Modules\Base\Database\ModuleTable;
use Tests\TestCase;

class DatabaseEngineNamingTest extends TestCase
{
    public function test_postgres_resolves_module_owned_tables_without_a_database_connection(): void
    {
        config(['database.connections.schema_test_pgsql' => [
            'driver' => 'pgsql',
            'host' => 'localhost',
            'port' => 5432,
            'database' => 'test_not_connected',
            'username' => 'test_not_connected',
            'password' => 'test_not_connected',
            'prefix' => '',
            'search_path' => implode(',', ModuleTable::schemas()),
        ]]);

        try {
            self::assertSame('inmotor.motor_policies', ModuleTable::name('motor_policies', 'inmotor', 'schema_test_pgsql'));
            self::assertSame('developer.issue_occurrences', ModuleTable::name('issue_occurrences', 'developer', 'schema_test_pgsql'));
            self::assertSame('public.jobs', ModuleTable::name('jobs', 'public', 'schema_test_pgsql'));
            self::assertInstanceOf(ModulePostgresBuilder::class, DB::connection('schema_test_pgsql')->getSchemaBuilder());
        } finally {
            DB::purge('schema_test_pgsql');
        }
    }

    public function test_mysql_and_mariadb_keep_flat_names_without_a_database_connection(): void
    {
        foreach (['mysql', 'mariadb'] as $engine) {
            $connection = 'schema_test_' . $engine;
            config(['database.connections.' . $connection => [
                'driver' => $engine,
                'host' => 'localhost',
                'port' => 3306,
                'database' => 'test_not_connected',
                'username' => 'test_not_connected',
                'password' => 'test_not_connected',
                'prefix' => '',
            ]]);

            try {
                self::assertSame('motor_policies', ModuleTable::name('motor_policies', 'inmotor', $connection));
                self::assertSame('jobs', ModuleTable::name('jobs', 'public', $connection));
            } finally {
                DB::purge($connection);
            }
        }
    }

    public function test_incorrect_explicit_table_owner_is_rejected(): void
    {
        $this->expectException(LogicException::class);
        ModuleTable::name('motor_policies', 'incore', 'sqlite');
    }
}
