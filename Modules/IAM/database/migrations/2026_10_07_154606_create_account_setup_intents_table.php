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
        Schema::create(ModuleTable::name('account_setup_intents', 'iam'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'iam');
            $table->uuid('id')->primary();
            $table->morphs('account');
            $table->string('panel_id', 40);
            $table->string('broker', 60);
            $table->char('credential_hash', 64);
            $table->string('status', 30)->default('pending')->index();
            $table->uuid('claim_token')->nullable();
            $table->timestamp('claimed_until')->nullable();
            $table->timestamp('deadline_at');
            $table->string('failure_code', 80)->nullable();
            $table->json('history');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('account_setup_intents', 'iam'));
    }
};
