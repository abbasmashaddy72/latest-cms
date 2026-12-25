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
        Schema::create(ModuleTable::name('compliance_reviews', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->foreignId('finding_id')->constrained('compliance_findings');
            $table->foreignId('developer_id')->constrained('users');
            $table->string('status', 40);
            $table->text('reason');
            $table->string('owner', 191);
            $table->timestamp('exception_expires_at')->nullable();
            $table->string('source_hash', 64);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('compliance_reviews', 'developer'));
    }
};
