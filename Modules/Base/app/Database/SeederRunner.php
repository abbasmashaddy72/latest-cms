<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Contracts\DemonstrationSeeder;
use ReflectionClass;
use RuntimeException;
use Spatie\Activitylog\Support\ActivityLogStatus;
use Throwable;

class SeederRunner
{
    private int $completed = 0;

    private int $skipped = 0;

    private array $processed = [];

    public function run(array $seeders, string $connectionName, ?Command $command = null): void
    {
        $this->completed = 0;
        $this->skipped = 0;
        $this->processed = [];

        if (
            ! Schema::connection($connectionName)->hasTable('seed_log')
            || ! Schema::connection($connectionName)->hasColumn('seed_log', 'hash')
        ) {
            throw new RuntimeException("The seed_log table or hash column is missing on [{$connectionName}]. Run migrations first.");
        }

        $status = app(ActivityLogStatus::class);
        $wasDisabled = $status->disabled();
        $status->disable();

        try {
            $this->seed($seeders, $connectionName, $command, []);

            $command?->info("Seeding finished: {$this->completed} completed, {$this->skipped} skipped.");
        } finally {
            $wasDisabled ? $status->disable() : $status->enable();
        }
    }

    private function seed(array $seeders, string $connectionName, ?Command $command, array $parents): void
    {
        foreach (array_unique($seeders) as $seeder) {
            if (in_array($seeder, $parents, true)) {
                throw new RuntimeException('Circular seeder dependency: ' . $seeder);
            }

            if (isset($this->processed[$seeder])) {
                continue;
            }

            $instance = app($seeder);

            if (! $instance instanceof Seeder) {
                throw new RuntimeException('Invalid seeder: ' . $seeder);
            }

            if ($instance instanceof DemonstrationSeeder) {
                throw new RuntimeException('Demo seeders cannot use system seed logging: ' . $seeder);
            }

            if (method_exists($instance, 'getSeeders')) {
                $command?->line('[GROUP] ' . class_basename($seeder));

                $this->seed($instance->getSeeders(), $connectionName, $command, [...$parents, $seeder]);

                $this->processed[$seeder] = true;

                continue;
            }

            $connection = DB::connection($connectionName);
            $name = class_basename($seeder);
            $hash = $this->hash($seeder);

            $history = $connection->getSchemaBuilder()->hasTable('seed_log_runs') ? $connection->table('seed_log_runs')->insertGetId([
                'seeder' => $seeder,
                'hash' => $hash,
                'status' => 'running',
                'started_at' => now(),
            ]) : null;
            $started = hrtime(true);

            try {
                $executed = $connection->transaction(function () use ($connection, $instance, $seeder, $hash, $name, $command): bool {
                    $now = now();

                    // The unique seeder key coordinates concurrent first-time runs.
                    // This provisional row is rolled back if the seeder fails.
                    $connection->table('seed_log')->insertOrIgnore([
                        'seeder' => $seeder,
                        'hash' => '', // Valid provisional value for the NOT NULL hash column.
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $log = $connection->table('seed_log')
                        ->where('seeder', $seeder)
                        ->lockForUpdate()
                        ->first();

                    if ($log === null) {
                        throw new RuntimeException("Cannot lock seed_log for [{$seeder}].");
                    }

                    if (! ($instance->repeatable ?? false) && $log->hash === $hash) {
                        return false;
                    }

                    $command?->line('[RUN] ' . $name);

                    $instance->setContainer(app());

                    if ($command !== null) {
                        $instance->setCommand($command);
                    }

                    app(SeederExecution::class)->run(
                        $connection->getName(),
                        fn () => Model::unguarded(fn () => $instance->__invoke()),
                    );

                    $connection->table('seed_log')
                        ->where('seeder', $seeder)
                        ->update([
                            'hash' => $hash,
                            'updated_at' => now(),
                        ]);

                    return true;
                }, 3);
            } catch (Throwable $exception) {
                if ($history !== null) {
                    $connection->table('seed_log_runs')
                        ->where('id', $history)
                        ->update([
                            'status' => 'failed',
                            'error' => mb_substr($exception->getMessage(), 0, 8000),
                            'finished_at' => now(),
                            'duration_ms' => (int) ((hrtime(true) - $started) / 1000000),
                        ]);
                }
                $command?->error('[FAIL] ' . $name . ': ' . $exception->getMessage());

                throw $exception;
            }

            if ($history !== null) {
                $connection->table('seed_log_runs')
                    ->where('id', $history)
                    ->update([
                        'status' => $executed ? 'completed' : 'skipped',
                        'finished_at' => now(),
                        'duration_ms' => (int) ((hrtime(true) - $started) / 1000000),
                    ]);
            }
            $this->processed[$seeder] = true;

            if (! $executed) {
                $this->skipped++;
                $command?->comment('[SKIP] ' . $name . ' (unchanged)');

                continue;
            }

            $this->completed++;
            $command?->info('[DONE] ' . $name);
        }
    }

    private function hash(string $seeder): string
    {
        $file = (new ReflectionClass($seeder))->getFileName();

        if ($file === false || ! is_file($file)) {
            throw new RuntimeException('Seeder file not found: ' . $seeder);
        }

        $hash = hash_file('sha256', $file);

        if ($hash === false) {
            throw new RuntimeException('Unable to hash seeder file: ' . $seeder);
        }

        return $hash;
    }
}
