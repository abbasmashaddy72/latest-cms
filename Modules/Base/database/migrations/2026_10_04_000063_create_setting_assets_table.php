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
        Schema::create(ModuleTable::name('setting_assets', 'base'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'base');
            $table->bigIncrements('id');
            $table->string('group', 255);
            $table->string('key', 255);
            $table->longText('value')->nullable();
            $table->string('type', 255)->default('json');
            $table->unique(['group', 'key'], 'setting_assets_group_key_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('setting_assets', 'base'));
    }
};
