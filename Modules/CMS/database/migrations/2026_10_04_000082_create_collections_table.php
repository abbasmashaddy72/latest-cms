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
        Schema::create(ModuleTable::name('collections', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->bigIncrements('id');
            $table->foreignId('block_type_id')->constrained('block_types')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('name', 255);
            $table->json('title')->nullable();
            $table->json('description')->nullable();
            $table->json('button_text')->nullable();
            $table->json('url')->nullable();
            $table->json('message')->nullable();
            $table->string('numeric_data', 255)->nullable();
            $table->string('icon', 255)->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->index(['is_active'], 'collections_is_active_index');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('collections', 'cms'));
    }
};
