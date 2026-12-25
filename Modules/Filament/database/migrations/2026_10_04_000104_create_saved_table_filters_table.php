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
        Schema::create(ModuleTable::name('saved_table_filters', 'filament'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'filament');
            $table->bigIncrements('id');
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('table_name', 255);
            $table->string('name', 255);
            $table->json('filters');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_shared')->default(false);
            $table->string('panel', 80)->default('legacy');
            $table->index(['user_id', 'panel']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('saved_table_filters', 'filament'));
    }
};
