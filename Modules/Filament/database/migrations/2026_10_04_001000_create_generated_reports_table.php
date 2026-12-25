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
        Schema::create(ModuleTable::name('generated_reports', 'filament'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'filament');
            $table->uuid('id')->primary();
            $table->string('user_type');
            $table->string('user_id', 36);
            $table->string('scope', 16);
            $table->string('scope_id', 36)->nullable();
            $table->string('permission');
            $table->string('title');
            $table->string('disk');
            $table->string('path');
            $table->string('filename');
            $table->timestamp('expires_at')->index();
            $table->index(['user_type', 'user_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('generated_reports', 'filament'));
    }
};
