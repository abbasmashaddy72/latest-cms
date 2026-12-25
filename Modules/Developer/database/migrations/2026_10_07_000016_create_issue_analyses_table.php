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
        Schema::create(ModuleTable::name('issue_analyses', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->foreignId('developer_issue_id')->constrained('issues')->cascadeOnDelete();
            $table->foreignId('developer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('analysis_request_id')->nullable()->unique()->constrained('issue_analysis_requests')->nullOnDelete();
            $table->string('status', 40)->default('review_required');
            $table->json('suggestion');
            $table->json('provider_metadata');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('issue_analyses', 'developer'));
    }
};
