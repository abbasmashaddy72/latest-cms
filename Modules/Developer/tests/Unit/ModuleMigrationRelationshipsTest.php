<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Developer\Developer\MigrationRelationships;
use Tests\TestCase;

class ModuleMigrationRelationshipsTest extends TestCase
{
    public function test_wrapped_schema_tables_match_other_module_migration_blocks(): void
    {
        $relationships = app(MigrationRelationships::class);
        $create = <<<'PHP'
        <?php
        Schema::create(ModuleTable::name('sample', 'inmotor'), function ($table) {
            $table->foreignId('owner_id')->constrained('users');
        });
        PHP;
        $later = <<<'PHP'
        <?php
        Schema::table(ModuleTable::name('sample'), function ($table) {
            $table->foreign('other_id')->references('id')->on('users');
        });
        PHP;

        $blocks = $relationships->blocks($create, 'create.php');
        self::assertSame('sample', $blocks[0]['table']);
        self::assertSame(['owner_id' => true], $blocks[0]['constraints']);
        $index = $relationships->index($relationships->blocks($later, 'later.php'), 'tenant');
        self::assertTrue($relationships->constrained('other_id', 'sample', 'tenant', $index));
    }
}
