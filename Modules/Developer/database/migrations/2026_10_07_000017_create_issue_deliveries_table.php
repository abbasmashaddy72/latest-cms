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
        Schema::create(ModuleTable::name('issue_deliveries', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->foreignId('developer_issue_id')->constrained('issues')->cascadeOnDelete();
            $table->foreignId('analysis_id')->nullable()->constrained('issue_analyses')->cascadeOnDelete();
            $table->string('event_key', 64)->unique();
            $table->string('event', 30);
            $table->string('status', 30)->default('pending')->index();
            $table->uuid('claim_token')->nullable();
            $table->timestamp('claimed_until')->nullable()->index();
            $table->timestamp('queued_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('issue_deliveries', 'developer'));
    }
};
