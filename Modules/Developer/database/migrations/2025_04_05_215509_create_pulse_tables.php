<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Pulse\Support\PulseMigration;
use Modules\Base\Database\ModuleTable;

return new class extends PulseMigration
{
    public function up(): void
    {
        if (! $this->shouldRun()) {
            return;
        }
        Schema::create(ModuleTable::name('pulse_values', 'developer'), function (Blueprint $table) {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->unsignedInteger('timestamp');
            $table->string('type');
            $table->mediumText('key');
            match ($this->driver()) {
                'mariadb', 'mysql' => $table->char('key_hash', 16)
                    ->charset('binary')
                    ->virtualAs('unhex(md5(`key`))'),
                'pgsql' => $table->uuid('key_hash')
                    ->storedAs('md5("key")::uuid'),
                'sqlite' => $table->string('key_hash'),
                default => throw new UnhandledMatchError,
            };
            $table->mediumText('value');
            $table->index('timestamp');
            // For trimming...
            $table->index('type');
            // For fast lookups and purging...
            $table->unique(['type', 'key_hash']);
            // For data integrity and upserts...
        });

        Schema::create(ModuleTable::name('pulse_entries', 'developer'), function (Blueprint $table) {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->unsignedInteger('timestamp');
            $table->string('type');
            $table->mediumText('key');
            match ($this->driver()) {
                'mariadb', 'mysql' => $table->char('key_hash', 16)
                    ->charset('binary')
                    ->virtualAs('unhex(md5(`key`))'),
                'pgsql' => $table->uuid('key_hash')
                    ->storedAs('md5("key")::uuid'),
                'sqlite' => $table->string('key_hash'),
                default => throw new UnhandledMatchError,
            };
            $table->bigInteger('value')->nullable();
            $table->index('timestamp');
            // For trimming...
            $table->index('type');
            // For purging...
            $table->index('key_hash');
            // For mapping...
            $table->index(['timestamp', 'type', 'key_hash', 'value']);
            // For aggregate queries...
        });

        Schema::create(ModuleTable::name('pulse_aggregates', 'developer'), function (Blueprint $table) {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->unsignedInteger('bucket');
            $table->unsignedMediumInteger('period');
            $table->string('type');
            $table->mediumText('key');
            match ($this->driver()) {
                'mariadb', 'mysql' => $table->char('key_hash', 16)
                    ->charset('binary')
                    ->virtualAs('unhex(md5(`key`))'),
                'pgsql' => $table->uuid('key_hash')
                    ->storedAs('md5("key")::uuid'),
                'sqlite' => $table->string('key_hash'),
                default => throw new UnhandledMatchError,
            };
            $table->string('aggregate');
            $table->decimal('value', 20, 2);
            $table->unsignedInteger('count')->nullable();
            $table->unique(['bucket', 'period', 'type', 'aggregate', 'key_hash']);
            // Force "on duplicate update"...
            $table->index(['period', 'bucket']);
            // For trimming...
            $table->index('type');
            // For purging...
            $table->index(['period', 'type', 'aggregate', 'bucket']);
            // For aggregate queries...
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('pulse_aggregates', 'developer'));

        Schema::dropIfExists(ModuleTable::name('pulse_entries', 'developer'));

        Schema::dropIfExists(ModuleTable::name('pulse_values', 'developer'));
    }
};
