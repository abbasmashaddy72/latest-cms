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
        Schema::create(ModuleTable::name('form_definitions', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 150)->unique();
            $table->json('fields');
            $table->text('success_message')->nullable();
            $table->string('notification_method', 16)->default('database');
            $table->string('recipient_email', 254)->nullable();
            $table->json('recipient_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('captcha')->default(true);
            $table->timestamps();
        });

        Schema::create(ModuleTable::name('form_submissions', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->id();
            $table->foreignId('form_definition_id')->constrained(ModuleTable::name('form_definitions', 'cms'))->restrictOnDelete();
            $table->text('payload');
            $table->json('search_hashes')->nullable();
            $table->string('status', 24)->default('new')->index();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('form_submissions', 'cms'));

        Schema::dropIfExists(ModuleTable::name('form_definitions', 'cms'));
    }
};
