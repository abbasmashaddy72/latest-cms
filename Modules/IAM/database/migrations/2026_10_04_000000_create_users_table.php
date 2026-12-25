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
        Schema::create(ModuleTable::name('users', 'iam'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'iam');
            $table->bigIncrements('id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('name', 255);
            $table->string('email', 255);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_renew_password_at')->nullable();
            $table->boolean('force_renew_password')->default(false);
            $table->string('remember_token', 100)->nullable();
            $table->json('theme_preferences')->nullable();
            $table->string('look_and_feel', 32)->nullable();
            $table->index(['branch_id'], 'users_branch_id_index');
            $table->unique(['email'], 'users_email_unique');
            $table->index(['force_renew_password'], 'users_force_renew_password_index');
            $table->index(['is_active'], 'users_is_active_index');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('users', 'iam'));
    }
};
