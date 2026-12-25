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
        Schema::create(ModuleTable::name('exports', 'filament'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'filament');
            $table->bigIncrements('id');
            $table->timestamp('completed_at')->nullable();
            $table->string('file_disk', 255);
            $table->string('file_name', 255)->nullable();
            $table->string('exporter', 255);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('successful_rows')->default(0);
            $table->string('user_type', 255);
            $table->unsignedBigInteger('user_id');
            $table->index(['user_type', 'user_id'], 'exports_user_type_user_id_index');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('exports', 'filament'));
    }
};
