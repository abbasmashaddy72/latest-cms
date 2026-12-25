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
        Schema::create(ModuleTable::name('impersonation_sessions', 'security'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'security');
            $table->uuid('id')->primary();
            $table->string('actor_key', 191);
            $table->string('subject_key', 191);
            $table->string('tenant_key', 191)->index();
            $table->string('token_hash', 64)->unique();
            $table->text('redirect_url');
            $table->text('reason');
            $table->timestamp('expires_at');
            $table->unsignedBigInteger('expires_epoch');
            $table->unsignedBigInteger('active_until_epoch')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('impersonation_sessions', 'security'));
    }
};
