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
        Schema::create(ModuleTable::name('menus', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->bigIncrements('id');
            $table->foreignId('parent_id')->nullable()->constrained('menus')->cascadeOnUpdate()->nullOnDelete();
            $table->json('name');
            $table->string('url', 255)->nullable();
            $table->boolean('is_external')->default(false);
            $table->string('type', 255);
            $table->string('icon', 255)->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->index(['is_active'], 'menus_is_active_index');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('menus', 'cms'));
    }
};
