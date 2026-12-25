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
        Schema::create(ModuleTable::name('locations', 'base'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'base');
            $table->bigIncrements('id');
            $table->string('locatable_type', 255);
            $table->unsignedBigInteger('locatable_id');
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);
            $table->float('accuracy')->nullable();
            $table->text('address')->nullable();
            $table->string('provider', 255)->default('openstreet_map');
            $table->string('source', 255)->default('manual');
            $table->timestamp('captured_at')->useCurrent();
            $table->json('metadata')->nullable();
            $table->index(['locatable_type', 'locatable_id', 'captured_at'], 'locations_locatable_type_locatable_id_captured_at_index');
            $table->index(['locatable_type', 'locatable_id'], 'locations_locatable_type_locatable_id_index');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('locations', 'base'));
    }
};
