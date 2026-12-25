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
        Schema::create(ModuleTable::name('password_reset_tokens', 'iam'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'iam');
            $table->string('email', 255);
            $table->string('token', 255);
            $table->primary(['email'], 'password_reset_tokens_email_primary');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('password_reset_tokens', 'iam'));
    }
};
