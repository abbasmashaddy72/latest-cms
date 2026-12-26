<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pages', 'has_reels')) {
            Schema::table('pages', function (Blueprint $table): void {
                $table->boolean('has_reels')->default(false)->after('has_comments');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pages', 'has_reels')) {
            Schema::table('pages', function (Blueprint $table): void {
                $table->dropColumn('has_reels');
            });
        }
    }
};
