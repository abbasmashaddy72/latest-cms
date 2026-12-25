<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Modules\Base\Database\MigrationPreflight;
use Tests\TestCase;

class MigrationPreflightConnectionTest extends TestCase
{
    public function test_explicit_connection_create_rejects_existing_table_before_running_migration(): void
    {
        $connection = (string) config('base.central_connection');
        $schema = Schema::connection($connection);
        $table = 'preflight_existing_connection_table';
        $path = tempnam(sys_get_temp_dir(), 'insure360-preflight-');
        self::assertIsString($path);

        try {
            $schema->create($table, static function (Blueprint $blueprint): void {
                $blueprint->id();
            });
            file_put_contents($path, <<<'SOURCE'
<?php
use Illuminate\Support\Facades\Schema;
return new class {
    public function up(): void
    {
        Schema::connection(config('base.central_connection'))->create('preflight_existing_connection_table', function ($table): void {
            $table->id();
        });
    }
};
SOURCE);
            $this->expectException(LogicException::class);
            $this->expectExceptionMessage('history requires reconciliation');
            app(MigrationPreflight::class)->assertCompatible([$path], $schema);
        } finally {
            $schema->dropIfExists($table);
            unlink($path);
        }
    }

    public function test_explicit_connection_create_with_new_table_is_accepted_without_executing_it(): void
    {
        $connection = (string) config('base.central_connection');
        $schema = Schema::connection($connection);
        $table = 'preflight_not_created_connection_table';
        $path = tempnam(sys_get_temp_dir(), 'insure360-preflight-');
        self::assertIsString($path);

        try {
            self::assertFalse($schema->hasTable($table));
            file_put_contents($path, <<<'SOURCE'
<?php
use Illuminate\Support\Facades\Schema;
return new class {
    public function up(): void
    {
        Schema::connection(config('base.central_connection'))->create('preflight_not_created_connection_table', function ($table): void {
            $table->id();
        });
    }
};
SOURCE);
            app(MigrationPreflight::class)->assertCompatible([$path], $schema);
            self::assertFalse($schema->hasTable($table));
        } finally {
            unlink($path);
        }
    }
}
