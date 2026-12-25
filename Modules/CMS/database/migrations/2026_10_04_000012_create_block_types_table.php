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
        Schema::create(ModuleTable::name('block_types', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->bigIncrements('id');
            $table->string('name', 255);
            $table->string('block_name', 255);
            $table->text('description')->nullable();
            $table->boolean('is_livewire')->default(false);
            $table->boolean('is_blade')->default(false);
            $table->boolean('has_title')->default(false);
            $table->boolean('has_description')->default(false);
            $table->boolean('has_button_text')->default(false);
            $table->boolean('has_url')->default(false);
            $table->boolean('has_image')->default(false);
            $table->boolean('has_multiple_images')->default(false);
            $table->boolean('has_message')->default(false);
            $table->boolean('has_numeric_data')->default(false);
            $table->boolean('has_icon')->default(false);
            $table->boolean('has_cart')->default(false);
            $table->boolean('has_download_button')->default(false);
            $table->boolean('has_data_source')->default(false);
            $table->boolean('has_items_per_row')->default(false);
            $table->boolean('has_text_alignment')->default(false);
            $table->boolean('has_slides')->default(false);
            $table->boolean('has_ratio')->default(false);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('block_types', 'cms'));
    }
};
