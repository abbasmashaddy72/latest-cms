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
        Schema::create(ModuleTable::name('blacklisted_ips', 'security'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'security');
            $table->bigIncrements('id');
            $table->string('ip_address', 255);
            $table->string('url', 255)->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('tenant_id', 255)->nullable();
            $table->timestamp('blacklisted_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->index(['ip_address'], 'blacklisted_ips_ip_address_index');
            $table->index(['tenant_id'], 'blacklisted_ips_tenant_id_index');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('blacklisted_ips', 'security'));
    }
};
