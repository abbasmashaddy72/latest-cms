<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Modules\Developer\Developer\FoundationInspector;
use Modules\Developer\Developer\MigrationRelationships;
use Tests\TestCase;

class FoundationStandardsTest extends TestCase
{
    public function test_another_tables_foreign_key_cannot_clear_a_missing_relationship(): void
    {
        $source = '<?php Schema::create("without_fk", function ($table) { $table->unsignedBigInteger("owner_id"); }); Schema::create("with_fk", function ($table) { $table->foreign("owner_id")->references("id")->on("owners"); });';
        self::assertContains('foreign-key:owner_id', array_column(app(FoundationInspector::class)->inspectSource($source, 'Modules/Base/database/migrations/fixture.php'), 'code'));
    }

    public function test_later_constraints_match_the_same_table_and_database_only(): void
    {
        $relationships = app(MigrationRelationships::class);
        $later = '<?php Schema::table("records", function ($table) { $table->foreign("owner_id")->references("id")->on("owners"); });';
        $index = $relationships->index($relationships->blocks($later, 'later.php'), 'central');
        $source = '<?php Schema::create("records", function ($table) { $table->unsignedBigInteger("owner_id"); });';
        $inspector = app(FoundationInspector::class);
        $path = 'Modules/Base/database/migrations/fixture.php';
        self::assertSame(['foreign-type:owner_id'], array_column($inspector->inspectSource($source, $path, [], $index, 'central'), 'code'));
        self::assertSame(['foreign-key:owner_id'], array_column($inspector->inspectSource($source, $path, [], $index, 'tenant'), 'code'));
        self::assertSame(['foreign-key:owner_id'], array_column($inspector->inspectSource($source, $path, [], $index, 'both'), 'code'));
    }

    public function test_comments_and_incomplete_foreign_builders_are_not_enforcement(): void
    {
        $source = '<?php Schema::create("records", function ($table) { $table->unsignedBigInteger("owner_id"); /* $table->foreign("owner_id")->references("id")->on("owners"); */ $table->foreign("owner_id"); });';
        self::assertSame(['foreign-key:owner_id'], array_column(app(FoundationInspector::class)->inspectSource($source, 'Modules/Base/database/migrations/fixture.php'), 'code'));
    }

    public function test_real_foundation_passes_graph_naming_foreign_type_disk_and_test_discovery_checks(): void
    {
        self::assertSame([], app(FoundationInspector::class)->inspect());
    }

    public function test_hidden_and_grouped_imports_and_translation_aliases_cannot_hide_business_dependencies(): void
    {
        $sources = [
            <<<'PHP'
            <?php namespace Modules\Base\Fixtures; use Modules\{CRM\Models\Lead as Lead, Base\Models\Country}; class Example { public function model(): string { return Lead::class; } }
            PHP,
            <<<'PHP'
            <?php namespace Modules\Base\Fixtures; class Example { public function model(): string { return 'Modules' . '\\CRM\\Models\\Lead'; } }
            PHP,
            <<<'PHP'
            <?php namespace Modules\Base\Fixtures; class Example { public function title(): string { return __('crm' . '::labels.name'); } }
            PHP,
            <<<'PHP'
            <?php namespace Modules\Base\Fixtures; use Filament\Forms\Components\TextInput; class Example {}
            PHP,
            <<<'PHP'
            <?php namespace Modules\Base\Fixtures; use App\Models\Central\Country; class Example {}
            PHP,
        ];

        foreach ($sources as $source) {
            $findings = app(FoundationInspector::class)->inspectSource($source, 'Modules/Base/app/Fixtures/Example.php');
            self::assertNotEmpty($findings, $source);
        }
    }

    public function test_namespace_table_disk_and_manual_fk_fixtures_require_narrow_reasons(): void
    {
        $inspector = app(FoundationInspector::class);
        $path = 'Modules/Base/app/Models/Example.php';
        $source = <<<'PHP'
        <?php namespace Wrong; use Illuminate\Support\Facades\Storage; class Example { protected $table = 'other'; public function file() { return Storage::disk('private'); } }
        PHP;
        $codes = array_column($inspector->inspectSource($source, $path), 'code');
        self::assertContains('namespace', $codes);
        self::assertContains('model-table', $codes);
        self::assertContains('default-disk', $codes);
        $migration = <<<'PHP'
        <?php $table->unsignedBigInteger('owner_id');
        PHP;
        $fkPath = 'Modules/Base/database/migrations/fixture.php';
        self::assertSame(['foreign-key:owner_id'], array_column($inspector->inspectSource($migration, $fkPath), 'code'));
        self::assertSame([], $inspector->inspectSource($migration, $fkPath, [$fkPath => ['foreign-key:owner_id' => 'Polymorphic owner spans named tables; no single-table FK is valid.']]));
    }

    public function test_compatibility_morph_key_is_allowed_but_importing_the_old_class_is_not(): void
    {
        $source = <<<'PHP'
        <?php namespace Modules\Base\Fixtures; use Modules\Base\Models\Country; class Example { public function aliases(): array { return ['App\Models\Central\Country' => Country::class]; } }
        PHP;
        self::assertSame([], app(FoundationInspector::class)->inspectSource($source, 'Modules/Base/app/Fixtures/Example.php'));
        $source = str_replace('use Modules\Base\Models\Country;', 'use App\Models\Central\Country;', $source);
        self::assertNotEmpty(app(FoundationInspector::class)->inspectSource($source, 'Modules/Base/app/Fixtures/Example.php'));
    }
}
