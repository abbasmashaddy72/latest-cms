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
        Schema::create(ModuleTable::name('issues', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->string('fingerprint', 64)->unique();
            $table->string('kind', 40)->index();
            $table->string('severity', 20)->index();
            $table->string('module', 120)->index();
            $table->string('tenant_key', 191)->nullable()->index();
            $table->string('actor_key', 191)->nullable();
            $table->string('request_key', 191)->nullable()->index();
            $table->string('job_key', 191)->nullable()->index();
            $table->string('release', 191)->index();
            $table->string('operation', 191);
            $table->string('status', 30)->default('open')->index();
            $table->unsignedBigInteger('occurrences')->default(1);
            $table->json('evidence');
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at')->index();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('last_alert_at')->nullable();
            $table->foreignId('assigned_developer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_escalation_alert_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('issues', 'developer'));
    }
};
