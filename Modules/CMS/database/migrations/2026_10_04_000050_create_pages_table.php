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
        Schema::create(ModuleTable::name('pages', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->bigIncrements('id');
            $table->json('draft_payload')->nullable();
            $table->timestamp('draft_publish_at')->nullable();
            $table->unsignedInteger('draft_revision')->default(0);
            $table->json('title');
            $table->string('slug', 255);
            $table->string('status', 255)->default('Draft');
            $table->boolean('is_front_page')->default(false);
            $table->boolean('has_comments')->default(false);
            $table->timestamp('publish_at')->nullable()->index();
            $table->timestamp('unpublish_at')->nullable()->index();
            $table->unsignedBigInteger('scheduled_by_id')->nullable();
            $table->string('publishing_error', 64)->nullable();
            $table->uuid('schedule_key')->nullable()->index();
            $table->boolean('is_reference')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('pages', 'cms'));
    }
};
