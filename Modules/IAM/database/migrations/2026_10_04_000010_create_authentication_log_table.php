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
        Schema::create(ModuleTable::name('authentication_log', 'iam'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'iam');
            $table->bigIncrements('id');
            $table->string('authenticatable_type', 255);
            $table->unsignedBigInteger('authenticatable_id');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('device_id')->nullable()->index();
            $table->string('device_name')->nullable();
            $table->boolean('is_trusted')->default(false);
            $table->timestamp('login_at')->nullable();
            $table->boolean('login_successful')->default(false);
            $table->timestamp('logout_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->boolean('is_suspicious')->default(false);
            $table->string('suspicious_reason')->nullable();
            $table->boolean('cleared_by_user')->default(false);
            $table->json('location')->nullable();
            $table->index(['authenticatable_type', 'authenticatable_id'], 'authentication_log_authenticatable_type_authenticata_5c397da030');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('authentication_log', 'iam'));
    }
};
