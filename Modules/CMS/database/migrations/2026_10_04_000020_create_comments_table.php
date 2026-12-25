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
        Schema::create(ModuleTable::name('comments', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->bigIncrements('id');
            $table->string('commentable_type', 255);
            $table->unsignedBigInteger('commentable_id');
            $table->string('commenter_type', 255)->nullable();
            $table->unsignedBigInteger('commenter_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained(ModuleTable::name('users', 'iam'))->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('comments')->cascadeOnUpdate()->nullOnDelete();
            $table->string('name', 255)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('message');
            $table->boolean('approved')->default(true);
            $table->dateTime('approved_at')->nullable();
            $table->index(['commentable_type', 'commentable_id'], 'comments_commentable_type_commentable_id_index');
            $table->index(['commenter_type', 'commenter_id'], 'comments_commenter_type_commenter_id_index');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('comments', 'cms'));
    }
};
