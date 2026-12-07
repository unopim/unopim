<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Stamp score rows written without timestamps with their product's last change,
     * so the dashboard does not count every complete product as enriched this week.
     *
     * Runs in chunks by id so a large catalogue is not locked by one table-wide update.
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

        $createdAt = DB::raw(sprintf('COALESCE(%s, %s)', $grammar->wrap('created_at'), $productChangedAt));

        DB::table('product_completeness')
            ->whereNull('updated_at')
            ->select('id')
            ->chunkById(1000, function (Collection $rows) use ($productChangedAt, $createdAt): void {
                DB::table('product_completeness')
                    ->whereIn('id', $rows->pluck('id')->all())
                    ->update([
                        'updated_at' => DB::raw($productChangedAt),
                        'created_at' => $createdAt,
                    ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {}
};
