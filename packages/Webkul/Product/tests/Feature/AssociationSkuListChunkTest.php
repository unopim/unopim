<?php

use Illuminate\Support\Facades\DB;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductAssociationRepository;
use Webkul\Product\Repositories\ProductRepository;

it('links every listed product when the list is longer than one lookup', function (): void {
    $product = Product::factory()->simple()->create();
    $early = Product::factory()->simple()->create();
    $late = Product::factory()->simple()->create();

    $skus = [$early->sku, ...array_map(fn (int $number): string => "CHUNK-MISSING-{$number}", range(1, 1200)), $late->sku, $product->sku];

    app(ProductAssociationRepository::class)->syncFromSkuList($product->id, 'related_products', $skus);

    expect(DB::table('product_associations')->where('product_id', $product->id)->orderBy('related_product_id')->pluck('related_product_id')->all())
        ->toBe([$early->id, $late->id]);
});

it('syncs a resolved product id only once across lookup chunks', function (): void {
    $product = Product::factory()->simple()->create();
    $target = Product::factory()->simple()->create(['sku' => 'CASE-TARGET']);
    $catalog = $this->mock(ProductRepository::class);
    $catalog->shouldReceive('findWhereIn')->twice()->andReturn(collect([$target]));

    $skus = [$target->sku, ...array_map(fn (int $number): string => "MISSING-{$number}", range(1, 999)), strtolower($target->sku)];
    app(ProductAssociationRepository::class)->syncFromSkuList($product->id, 'related_products', $skus);

    expect(DB::table('product_associations')->where('product_id', $product->id)->pluck('related_product_id')->all())
        ->toBe([$target->id]);
});
