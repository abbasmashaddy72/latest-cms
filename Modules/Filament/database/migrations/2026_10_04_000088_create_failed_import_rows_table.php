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
        Schema::create(ModuleTable::name('failed_import_rows', 'filament'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'filament');
            $table->bigIncrements('id');
            $table->json('data');
            $table->foreignId('import_id')->constrained('imports')->cascadeOnUpdate()->cascadeOnDelete();
            $table->text('validation_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('failed_import_rows', 'filament'));
    }
};
