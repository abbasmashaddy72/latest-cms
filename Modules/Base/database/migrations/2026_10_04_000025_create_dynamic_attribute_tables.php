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
        Schema::create(ModuleTable::name('dynamic_attributes', 'base'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'base');
            $table->bigIncrements('id');
            $table->string('attributable_type', 255);
            $table->unsignedBigInteger('attributable_id');
            $table->string('name', 255);
            $table->string('type', 255);
            $table->boolean('is_repeater')->default(false);
            $table->boolean('is_required')->default(false);
            $table->integer('display_order')->default(0);
            $table->json('options')->nullable();
            $table->index(['attributable_type', 'attributable_id'], 'dynamic_attributes_attributable_type_attributable_id_index');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create(ModuleTable::name('dynamic_attribute_values', 'base'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'base');
            $table->bigIncrements('id');
            $table->string('valuable_type', 255);
            $table->unsignedBigInteger('valuable_id');
            $table->json('attributes');
            $table->index(['valuable_type', 'valuable_id'], 'dynamic_attribute_values_valuable_type_valuable_id_index');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('dynamic_attribute_values', 'base'));

        Schema::dropIfExists(ModuleTable::name('dynamic_attributes', 'base'));
    }
};
