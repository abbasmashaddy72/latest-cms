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
        Schema::create(ModuleTable::name('security_event_resolutions', 'security'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'security');
            $table->bigIncrements('id');
            $table->foreignId('security_event_id')->unique()->constrained('security_events')->restrictOnDelete();
            $table->string('actor_key', 191);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('security_event_resolutions', 'security'));
    }
};
