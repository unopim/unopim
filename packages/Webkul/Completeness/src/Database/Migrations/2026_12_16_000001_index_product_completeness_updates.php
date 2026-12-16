<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Support dashboard lookups of recently rescored products.
     */
    public function up(): void
    {
        Schema::table('product_completeness', function (Blueprint $table): void {
            $table->index(['updated_at', 'product_id'], 'completeness_updated_product_idx');
        });
    }

    /**
     * Remove the dashboard lookup index.
     */
    public function down(): void
    {
        Schema::table('product_completeness', function (Blueprint $table): void {
            $table->dropIndex('completeness_updated_product_idx');
        });
    }
};
