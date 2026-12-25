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
        Schema::create(ModuleTable::name('newsletter_subscribers', 'cms'), function (Blueprint $table): void {
            ModuleTable::comment($table, 'cms');
            $table->bigIncrements('id');
            $table->string('name', 255)->nullable();
            $table->string('email', 255);
            $table->boolean('is_active')->default(true);
            $table->dateTime('subscription_date')->useCurrent();
            $table->dateTime('unsubscription_date')->nullable();
            $table->text('unsubscription_reason')->nullable();
            $table->unique(['email'], 'newsletter_subscribers_email_unique');
            $table->index(['is_active'], 'newsletter_subscribers_is_active_index');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ModuleTable::name('newsletter_subscribers', 'cms'));
    }
};
