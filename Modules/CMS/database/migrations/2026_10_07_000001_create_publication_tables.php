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
        Schema::create(ModuleTable::name('content_versions', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->id();
            $table->string('content_type', 191);
            $table->unsignedBigInteger('content_id');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('content_hash', 64);
            $table->json('snapshot');
            $table->index(['content_type', 'content_id', 'id'], 'cms_version_content_index');
            $table->timestamp('created_at');
        });

        Schema::create(ModuleTable::name('publication_events', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->id();
            $table->morphs('content');
            $table->uuid('schedule_key');
            $table->string('action', 24);
            $table->string('outcome', 32);
            $table->string('reason', 64)->nullable();
            $table->text('review_reason')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('operation_hash', 64)->unique();
            $table->index(['content_type', 'content_id', 'created_at'], 'cms_publication_content_index');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('publication_events', 'cms'));

        Schema::dropIfExists(ModuleTable::name('content_versions', 'cms'));
    }
};
