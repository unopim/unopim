<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Webkul\Admin\DataGrids\Catalog\ProductDataGrid;

return new class extends Migration
{
    /**
     * Move every saved view page size outside the product grid options to the nearest option below it.
     */
    public function up(): void
    {
        $options = resolve(ProductDataGrid::class)->getPerPageOptions();

        DB::table('product_grid_views')->lazyById()->each(function (object $view) use ($options): void {
            $payload = json_decode((string) $view->payload, true);

            if (! is_array($payload) || in_array($payload['perPage'] ?? null, $options, true)) {
                return;
            }

            $payload['perPage'] = $this->nearestOption((int) ($payload['perPage'] ?? 0), $options);

            DB::table('product_grid_views')->where('id', $view->id)->update(['payload' => json_encode($payload)]);
        });
    }

    /**
     * The old page sizes are not kept, so there is nothing to roll back.
     */
    public function down(): void {}

    /**
     * @param  array<int, int>  $options
     */
    private function nearestOption(int $perPage, array $options): int
    {
        $lower = array_filter($options, fn (int $option): bool => $option <= $perPage);

        return $lower === [] ? min($options) : max($lower);
    }
};
