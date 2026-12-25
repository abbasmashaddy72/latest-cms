<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Database\ModuleTable;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(ModuleTable::name('seed_log', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->string('seeder')->unique();
            $table->char('hash', 64);
            $table->timestamps();
        });

        Schema::create(ModuleTable::name('seed_log_runs', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->string('seeder');
            $table->char('hash', 64);
            $table->string('status', 24);
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->index(['seeder', 'started_at']);
            $table->index(['status', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('seed_log_runs', 'developer'));

        Schema::dropIfExists(ModuleTable::name('seed_log', 'developer'));
    }
};
