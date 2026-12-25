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
        Schema::create(ModuleTable::name('issue_occurrences', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->foreignId('developer_issue_id')->constrained('issues')->cascadeOnDelete();
            $table->string('release', 191)->index();
            $table->string('request_key', 191)->nullable();
            $table->string('job_key', 191)->nullable();
            $table->string('actor_key', 191)->nullable();
            $table->json('metadata');
            $table->index(['developer_issue_id', 'created_at'], 'developer_issue_occurrence_age_index');
            $table->index(['request_key', 'developer_issue_id'], 'issue_occurrences_request_lookup');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('issue_occurrences', 'developer'));
    }
};
