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
        Schema::create(ModuleTable::name('seo_metas', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->bigIncrements('id');
            $table->string('image_path', 1024)->nullable();
            $table->string('seoable_type', 255);
            $table->unsignedBigInteger('seoable_id');
            $table->json('title');
            $table->json('description')->nullable();
            $table->boolean('indexable')->default(true);
            $table->index(['seoable_type', 'seoable_id'], 'seo_metas_seoable_type_seoable_id_index');
            $table->string('canonical_path', 255)->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('seo_metas', 'cms'));
    }
};
