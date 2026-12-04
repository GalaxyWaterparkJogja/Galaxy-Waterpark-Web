<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX_NAME = 'reviews_status_created_at_index';

    public function up(): void
    {
        if (
            Schema::hasTable('reviews')
            && Schema::hasColumn('reviews', 'status')
            && Schema::hasColumn('reviews', 'created_at')
            && ! Schema::hasIndex('reviews', self::INDEX_NAME)
        ) {
            Schema::table('reviews', function (Blueprint $table): void {
                $table->index(['status', 'created_at'], self::INDEX_NAME);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('reviews') && Schema::hasIndex('reviews', self::INDEX_NAME)) {
            Schema::table('reviews', function (Blueprint $table): void {
                $table->dropIndex(self::INDEX_NAME);
            });
        }
    }
};
