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
        Schema::create(ModuleTable::name('breezy_sessions', 'iam'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'iam');
            $table->bigIncrements('id');
            $table->string('authenticatable_type', 255);
            $table->unsignedBigInteger('authenticatable_id');
            $table->string('panel_id', 255)->nullable();
            $table->string('guard', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->index(['authenticatable_type', 'authenticatable_id'], 'breezy_sessions_authenticatable_type_authenticatable_id_index');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('breezy_sessions', 'iam'));
    }
};
