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
        Schema::create(ModuleTable::name('compliance_runs', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->string('source_hash', 64)->index();
            $table->string('analyzer_version', 30);
            $table->json('report');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('compliance_runs', 'developer'));
    }
};
