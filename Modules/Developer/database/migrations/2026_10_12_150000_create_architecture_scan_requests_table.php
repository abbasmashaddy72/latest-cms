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
        Schema::create(ModuleTable::name('architecture_scan_requests', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->foreignId('requested_by')->index()->constrained('users')->noActionOnUpdate()->noActionOnDelete();
            $table->string('status', 20)->default('queued')->index();
            $table->string('source_hash', 64);
            $table->string('analyzer_version', 30);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('progress_stage', 40)->nullable();
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->string('failure_code', 120)->nullable();
            $table->foreignId('compliance_run_id')->nullable()->index()->constrained('compliance_runs')->noActionOnUpdate()->noActionOnDelete();
            $table->timestamp('claimed_until')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('architecture_scan_requests', 'developer'));
    }
};
