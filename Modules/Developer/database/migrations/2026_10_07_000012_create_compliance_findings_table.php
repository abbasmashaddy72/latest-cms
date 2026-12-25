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
        Schema::create(ModuleTable::name('compliance_findings', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->string('fingerprint', 64)->unique();
            $table->string('rule_id', 120)->index();
            $table->string('category', 80)->index();
            $table->string('severity', 20)->index();
            $table->string('module', 191);
            $table->string('file', 512);
            $table->text('reason');
            $table->string('status', 40)->default('open')->index();
            $table->string('owner', 191);
            $table->text('exception_reason')->nullable();
            $table->timestamp('exception_expires_at')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->string('source_hash', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('compliance_findings', 'developer'));
    }
};
