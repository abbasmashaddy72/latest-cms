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
        Schema::create(ModuleTable::name('media', 'base'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'base');
            $table->bigIncrements('id');
            $table->string('model_type', 255);
            $table->string('model_id', 255);
            $table->uuid('uuid')->nullable();
            $table->string('collection_name', 255);
            $table->string('name', 255);
            $table->string('file_name', 255);
            $table->string('mime_type', 255)->nullable();
            $table->string('disk', 255);
            $table->string('conversions_disk', 255)->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable();
            $table->index(['model_type', 'model_id'], 'media_model_type_model_id_index');
            $table->index(['order_column'], 'media_order_column_index');
            $table->unique(['uuid'], 'media_uuid_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('media', 'base'));
    }
};
