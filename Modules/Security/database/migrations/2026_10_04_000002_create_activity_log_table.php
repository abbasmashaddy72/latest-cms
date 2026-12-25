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
        Schema::create(ModuleTable::name('activity_log', 'security'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'security');
            $table->bigIncrements('id');
            $table->string('log_name', 255)->nullable();
            $table->text('description');
            // Nullable for existing model activity; unique mandatory audit receipts are immutable.
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->string('subject_type', 255)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('causer_type', 255)->nullable();
            $table->unsignedBigInteger('causer_id')->nullable();
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();
            $table->string('event', 255)->nullable();
            $table->index(['log_name'], 'activity_log_log_name_index');
            $table->index(['causer_type', 'causer_id'], 'activity_log_causer_type_causer_id_index');
            $table->index(['subject_type', 'subject_id'], 'activity_log_subject_type_subject_id_index');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('activity_log', 'security'));
    }
};
