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
        Schema::create(ModuleTable::name('schedule_executions', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->uuid('id')->primary();
            $table->char('task_key', 64);
            $table->string('description', 255);
            $table->string('module', 64)->nullable()->index();
            $table->string('expression', 120)->nullable();
            $table->string('timezone', 100)->nullable();
            $table->string('status', 20)->index();
            $table->string('trigger', 20)->default('scheduled');
            $table->string('tenant_id', 191)->nullable()->index();
            $table->timestamp('started_at')->index();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->integer('exit_code')->nullable();
            $table->string('failure_type', 191)->nullable();
            $table->index(['task_key', 'started_at']);
            $table->index(['task_key', 'status', 'finished_at']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('schedule_executions', 'developer'));
    }
};
