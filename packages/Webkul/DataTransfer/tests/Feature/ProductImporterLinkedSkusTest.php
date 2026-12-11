<?php

use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Helpers\Importers\Product\SKUStorage;
use Webkul\Product\Models\Product;

/**
 * The SKU storage the importer resolves links against, after it loaded the SKUs the given rows link to.
 *
 * @param  array<int, array<string, mixed>>  $rows
 */
function linkedSkuStorage(array $rows): SKUStorage
{
    $importer = app(Importer::class);

    (new ReflectionMethod($importer, 'loadAssociatedSkus'))->invoke($importer, $rows);

    return (new ReflectionProperty($importer, 'skuStorage'))->getValue($importer);
}

it('loads the catalog products a batch links to before it saves the batch', function (): void {
    $related = Product::factory()->simple()->create();
    $upSell = Product::factory()->simple()->create();

    $storage = linkedSkuStorage([['sku' => 'LINK-NEW-1', 'related_products' => " {$related->sku} ,", 'up_sells' => $upSell->sku]]);

    expect($storage->has($related->sku))->toBeTrue()
        ->and($storage->has($upSell->sku))->toBeTrue();
});

it('reads no more linked SKUs from one cell than a list of products holds', function (): void {
    $first = Product::factory()->simple()->create();
    $beyond = Product::factory()->simple()->create();

    $cell = implode(',', [$first->sku, ...array_map(fn (int $number): string => "LINK-MISSING-{$number}", range(1, 999)), $beyond->sku]);

    $storage = linkedSkuStorage([['sku' => 'LINK-NEW-2', 'cross_sells' => $cell]]);

    expect($storage->has($first->sku))->toBeTrue()
        ->and($storage->has($beyond->sku))->toBeFalse();
});
