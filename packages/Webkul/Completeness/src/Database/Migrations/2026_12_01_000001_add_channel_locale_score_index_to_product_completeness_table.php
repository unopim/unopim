<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('product_completeness', function (Blueprint $table): void {
            $table->index(['channel_id', 'locale_id', 'score'], 'pc_channel_locale_score_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_completeness', function (Blueprint $table): void {
            $table->dropIndex('pc_channel_locale_score_idx');
        });
    }
};
