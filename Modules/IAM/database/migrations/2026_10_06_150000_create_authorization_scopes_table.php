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
        Schema::create(ModuleTable::name('authorization_scopes', 'iam'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'iam');
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('resource_key', 120);
            $table->string('scope', 32);
            $table->json('department_ids')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable()->comment('Adapter-defined business-unit identifier, not a cross-database FK');
            $table->unique(['user_id', 'resource_key']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('authorization_scopes', 'iam'));
    }
};
