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
        // Tenant migrations must never create or modify platform-owned layout records.
        if (tenancy()->initialized) {
            return;
        }

        Schema::connection(config('base.central_connection'))
            ->create(ModuleTable::name('dashboard_global_layouts', 'filament'), function (Blueprint $table): void {
                ModuleTable::comment($table, 'filament');
                $table->id();
                $table->string('panel', 80)->unique();
                $table->json('widget_ids');
                $table->unsignedSmallInteger('schema_version')->default(1);
                $table->timestamps();
            });
    }

    public function down(): void
    {
        if (! tenancy()->initialized) {
            Schema::connection(config('base.central_connection'))->dropIfExists(ModuleTable::name('dashboard_global_layouts', 'filament'));
        }
    }
};
