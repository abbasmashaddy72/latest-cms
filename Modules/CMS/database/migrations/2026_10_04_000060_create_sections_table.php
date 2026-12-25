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
        Schema::create(ModuleTable::name('sections', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->bigIncrements('id');
            $table->string('sectionable_type', 255);
            $table->unsignedBigInteger('sectionable_id');
            $table->string('background_type', 255);
            $table->string('background_color', 255)->nullable();
            $table->string('background_abstract', 255)->nullable();
            $table->string('combination_type', 255)->nullable();
            $table->json('title')->nullable();
            $table->json('message')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('order')->default(0);
            $table->json('blocks')->nullable();
            $table->json('appearance')->nullable();
            $table->index(['is_active'], 'sections_is_active_index');
            $table->index(['sectionable_type', 'sectionable_id'], 'sections_sectionable_type_sectionable_id_index');
            $table->foreignId('reusable_section_id')->nullable()->constrained('reusable_sections')->restrictOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('sections', 'cms'));
    }
};
