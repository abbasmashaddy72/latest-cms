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
        Schema::create(ModuleTable::name('tenant_user_impersonation_tokens', 'security'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'security');
            $table->string('token', 128);
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('user_id', 255);
            $table->string('auth_guard', 255);
            $table->string('redirect_url', 255);
            $table->primary(['token'], 'tenant_user_impersonation_tokens_token_primary');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('tenant_user_impersonation_tokens', 'security'));
    }
};
