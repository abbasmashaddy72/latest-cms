<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Contracts\DemonstrationSeeder;
use Modules\Base\Database\SeederExecution;
use Modules\Base\Database\SeederRunner;
use Modules\Tenant\DemoData\DemoProvenance;
use Modules\Tenant\DemoData\DemoSeederRunner;
use RuntimeException;
use Spatie\Activitylog\Support\ActivityLogStatus;
use Tests\TestCase;

class SeederRunnerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('seed_log', function (Blueprint $table): void {
            $table->id();
            $table->string('seeder')->unique();
            $table->char('hash', 64); // Match the shipped migration's NOT NULL constraint.
            $table->timestamps();
        });
        Schema::create('seed_fixture', function (Blueprint $table): void {
            $table->id();
            $table->string('value');
        });
        FailureSeederFixture::$fails = true;
    }

    public function test_system_and_demo_seeders_suppress_activity_and_restore_logging(): void
    {
        config(['activitylog.database_connection' => config('database.default')]);
        (require module_path('Security', 'database/migrations/2026_10_04_000002_create_activity_log_table.php'))->up();
        $status = app(ActivityLogStatus::class);
        $status->enable();

        app(SeederRunner::class)->run([ActivitySeederFixture::class], config('database.default'));
        self::assertSame(0, DB::table('activity_log')->count());
        self::assertFalse($status->disabled());

        $provenance = app(DemoProvenance::class);
        $provenance->begin('activity-fixture', 'activity-fixture');

        try {
            app(DemoSeederRunner::class)->run([DemoActivitySeederFixture::class]);
            self::assertSame(0, DB::table('activity_log')->count());
            self::assertFalse($status->disabled());

            $status->disable();
            app(DemoSeederRunner::class)->run([DemoActivitySeederFixture::class]);
            self::assertTrue($status->disabled());
        } finally {
            $provenance->finish();
            $status->enable();
        }

        activity()->log('ordinary-activity-after-seeding');
        self::assertSame(1, DB::table('activity_log')->count());
    }

    public function test_nonnullable_seed_log_accepts_first_seeding_and_skips_unchanged_hash(): void
    {
        $runner = app(SeederRunner::class);
        $runner->run([SuccessSeederFixture::class], config('database.default'));
        $hash = DB::table('seed_log')->where('seeder', SuccessSeederFixture::class)->value('hash');

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
        self::assertSame(1, DB::table('seed_fixture')->count());

        $runner->run([SuccessSeederFixture::class], config('database.default'));
        self::assertSame(1, DB::table('seed_fixture')->count());
        self::assertSame($hash, DB::table('seed_log')->where('seeder', SuccessSeederFixture::class)->value('hash'));
    }

    public function test_failed_leaf_rolls_back_and_parent_retry_resumes_without_duplicates(): void
    {
        $runner = app(SeederRunner::class);
        $status = app(ActivityLogStatus::class);
        $status->enable();

        try {
            $runner->run([ParentSeederFixture::class], config('database.default'));
            self::fail('Failure was swallowed.');
        } catch (RuntimeException) {
        }
        self::assertFalse($status->disabled());
        self::assertSame(['success'], DB::table('seed_fixture')->pluck('value')->all());
        self::assertSame([SuccessSeederFixture::class], DB::table('seed_log')->pluck('seeder')->all());
        FailureSeederFixture::$fails = false;
        $runner->run([ParentSeederFixture::class], config('database.default'));
        $runner->run([ParentSeederFixture::class], config('database.default'));
        self::assertSame([
            'success',
            'retried',
        ], DB::table('seed_fixture')->pluck('value')->all());
        self::assertSame(2, DB::table('seed_log')->count());
        $status->disable();
        $runner->run([ParentSeederFixture::class], config('database.default'));
        self::assertTrue($status->disabled());
    }

    public function test_repeatable_reference_seeders_reexecute_but_keep_one_seed_log_row(): void
    {
        RepeatableReferenceFixture::$revision = 'v1';
        $runner = app(SeederRunner::class);
        $runner->run([RepeatableReferenceFixture::class], config('database.default'));
        DB::table('seed_log')->where('seeder', RepeatableReferenceFixture::class)->update(['created_at' => '2024-01-01 00:00:00']);
        RepeatableReferenceFixture::$revision = 'v2';
        $runner->run([RepeatableReferenceFixture::class], config('database.default'));
        self::assertSame(['v2'], DB::table('seed_fixture')->pluck('value')->all());
        self::assertSame(1, DB::table('seed_log')->where('seeder', RepeatableReferenceFixture::class)->count());
        self::assertSame('2024-01-01 00:00:00', DB::table('seed_log')->where('seeder', RepeatableReferenceFixture::class)->value('created_at'));
    }

    public function test_leaf_receives_connection_bound_seeder_execution_scope(): void
    {
        $connectionName = config('database.default');
        $runner = app(SeederRunner::class);
        $runner->run([ScopedSeederFixture::class], $connectionName);

        self::assertSame(1, DB::table('seed_log')->where('seeder', ScopedSeederFixture::class)->count());
        self::assertFalse(app(SeederExecution::class)->activeFor($connectionName));
    }

    public function test_circular_seeder_graph_fails_without_marking_completion(): void
    {
        try {
            app(SeederRunner::class)->run([CircularSeederFixture::class], config('database.default'));
            self::fail('Cycle accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Circular', $exception->getMessage());
        }
        self::assertSame(0, DB::table('seed_log')->count());
    }
}
class ParentSeederFixture extends Seeder
{
    public function getSeeders(): array
    {
        return [
            SuccessSeederFixture::class,
            FailureSeederFixture::class,
        ];
    }
}
class SuccessSeederFixture extends Seeder
{
    public function run(): void
    {
        DB::table('seed_fixture')
            ->insert(['value' => 'success']);
    }
}
class FailureSeederFixture extends Seeder
{
    public static bool $fails = true;

    public function run(): void
    {
        DB::table('seed_fixture')
            ->insert(['value' => 'retried']);

        if (self::$fails) {
            throw new RuntimeException('Retry fixture.');
        }
    }
}
class CircularSeederFixture extends Seeder
{
    public function getSeeders(): array
    {
        return [self::class];
    }
}

class RepeatableReferenceFixture extends Seeder
{
    public static string $revision = 'v1';

    public bool $repeatable = true;

    public function run(): void
    {
        DB::table('seed_fixture')->updateOrInsert(['id' => 999], ['value' => self::$revision]);
    }
}

class ScopedSeederFixture extends Seeder
{
    public function run(): void
    {
        if (! app(SeederExecution::class)->activeFor(DB::getDefaultConnection())) {
            throw new RuntimeException('SeederRunner did not activate a connection-bound seeding context.');
        }
    }
}

class ActivitySeederFixture extends Seeder
{
    public function run(): void
    {
        activity()->log('system-seed-activity');
    }
}

class DemoActivitySeederFixture extends Seeder implements DemonstrationSeeder
{
    public function run(): void
    {
        activity()->log('demo-seed-activity');
    }
}
