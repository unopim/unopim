<?php

use Illuminate\Support\Facades\DB;
use Webkul\Product\Models\ProductGridView;
use Webkul\User\Models\Admin;

it('moves saved view page sizes outside the grid options to the nearest option below', function (): void {
    $adminId = Admin::factory()->create()->id;

    $views = collect(['Odd 25' => 25, 'Too big 100' => 100, 'Too small 5' => 5, 'Valid 30' => 30])
        ->mapWithKeys(fn (int $perPage, string $name): array => [$name => DB::table('product_grid_views')->insertGetId([
            'name'       => $name,
            'admin_id'   => $adminId,
            'is_shared'  => false,
            'payload'    => json_encode(['filters' => [], 'columns' => ['sku'], 'sort' => [], 'perPage' => $perPage]),
            'created_at' => now(),
            'updated_at' => now(),
        ])]);

    $migration = require base_path('packages/Webkul/Product/src/Database/Migrations/2026_12_01_120000_limit_saved_product_grid_view_page_sizes.php');
    $migration->up();

    expect(ProductGridView::query()->find($views['Odd 25'])->payload['perPage'])->toBe(20)
        ->and(ProductGridView::query()->find($views['Too big 100'])->payload['perPage'])->toBe(50)
        ->and(ProductGridView::query()->find($views['Too small 5'])->payload['perPage'])->toBe(10)
        ->and(ProductGridView::query()->find($views['Valid 30'])->payload['perPage'])->toBe(30);
});
