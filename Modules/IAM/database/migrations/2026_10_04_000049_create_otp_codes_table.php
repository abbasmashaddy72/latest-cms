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
        Schema::create(ModuleTable::name('otp_codes', 'iam'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'iam');
            $table->bigIncrements('id');
            $table->string('code', 255);
            $table->string('email', 255);
            $table->dateTime('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('otp_codes', 'iam'));
    }
};
