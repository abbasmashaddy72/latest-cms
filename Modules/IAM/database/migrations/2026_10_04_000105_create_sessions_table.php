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
        Schema::create(ModuleTable::name('sessions', 'iam'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'iam');
            $table->string('id', 255);
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity');
            $table->index(['last_activity'], 'sessions_last_activity_index');
            $table->primary(['id'], 'sessions_id_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('sessions', 'iam'));
    }
};
