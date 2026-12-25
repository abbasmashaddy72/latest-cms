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
        Schema::create(ModuleTable::name('reusable_sections', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->id();
            $table->json('title');
            $table->string('slug', 150)->unique();
            $table->string('slot', 24)->default('content');
            $table->string('status', 24)->default('draft');
            $table->json('draft_payload')->nullable();
            $table->unsignedInteger('draft_revision')->default(0);
            $table->timestamp('draft_publish_at')->nullable()->index();
            $table->timestamp('publish_at')->nullable()->index();
            $table->timestamp('unpublish_at')->nullable()->index();
            $table->foreignId('scheduled_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('publishing_error', 64)->nullable();
            $table->uuid('schedule_key')->nullable()->index();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('reusable_sections', 'cms'));
    }
};
