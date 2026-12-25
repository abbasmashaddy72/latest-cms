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
        Schema::create(ModuleTable::name('security_events', 'security'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'security');
            $table->id();
            $table->string('event_type', 80);
            $table->string('severity', 16);
            $table->string('tenant_key', 191)->nullable()->comment('Retained opaque cross-database audit identity');
            $table->string('actor_key', 191)->nullable()->comment('Actor may belong to a separate tenant database');
            $table->string('subject_type', 191)->nullable();
            $table->string('subject_key', 191)->nullable();
            $table->string('receipt_key', 191)->unique();
            $table->json('properties');
            $table->index(['tenant_key', 'severity', 'created_at']);
            $table->index(['event_type', 'created_at']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('security_events', 'security'));
    }
};
