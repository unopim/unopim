<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Stamp score rows written without timestamps with their product's last change,
     * so the dashboard does not count every complete product as enriched this week.
     */
    public function up(): void
    {
        $grammar = DB::getQueryGrammar();

        $productChangedAt = sprintf(
            '(SELECT COALESCE(%s, %s) FROM %s WHERE %s = %s)',
            $grammar->wrap('products.updated_at'),
            $grammar->wrap('products.created_at'),
            $grammar->wrapTable('products'),
            $grammar->wrap('products.id'),
            $grammar->wrap('product_completeness.product_id'),
        );

        DB::table('product_completeness')
            ->whereNull('updated_at')
            ->update([
                'updated_at' => DB::raw($productChangedAt),
                'created_at' => DB::raw(sprintf('COALESCE(%s, %s)', $grammar->wrap('created_at'), $productChangedAt)),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {}
};
