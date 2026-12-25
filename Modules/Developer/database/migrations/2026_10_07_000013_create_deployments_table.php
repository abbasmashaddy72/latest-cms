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
        Schema::create(ModuleTable::name('deployments', 'developer'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'developer');
            $table->id();
            $table->string('identity', 64)->unique();
            $table->string('release', 191)->index();
            $table->string('commit_reference', 64);
            $table->string('source_hash', 64)->index();
            $table->string('state', 30);
            $table->string('reason', 1000);
            $table->json('environment');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('deployments', 'developer'));
    }
};
