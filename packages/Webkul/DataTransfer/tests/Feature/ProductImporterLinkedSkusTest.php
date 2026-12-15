<?php

use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Helpers\Importers\Product\SKUStorage;
use Webkul\DataTransfer\Models\JobTrackBatch;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductAssociation;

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

it('loads linked SKUs beyond the first thousand entries in a cell', function (): void {
    $first = Product::factory()->simple()->create();
    $beyond = Product::factory()->simple()->create();

    $cell = implode(',', [$first->sku, ...array_map(fn (int $number): string => "LINK-MISSING-{$number}", range(1, 999)), $beyond->sku]);

    $storage = linkedSkuStorage([['sku' => 'LINK-NEW-2', 'cross_sells' => $cell]]);

    expect($storage->has($first->sku))->toBeTrue()
        ->and($storage->has($beyond->sku))->toBeTrue();
});

it('links a target inserted by a later batch and preserves links when a target stays missing', function (): void {
    $source = Product::factory()->simple()->create();
    $later = 'LATER-BATCH-SKU';
    $batch = JobTrackBatch::factory()->create(['data' => [
        ['sku' => $source->sku, 'related_products' => $later],
    ]]);
    $target = Product::factory()->simple()->create(['sku' => $later]);
    $importer = app(Importer::class);

    $importer->linkBatch($batch);
    expect($source->refresh()->values['associations']['related_products'])->toBe([$later]);
    ProductAssociation::query()->where('product_id', $source->id)->where('related_product_id', $target->id)->delete();
    $importer->linkBatch($batch);
    $this->assertDatabaseHas('product_associations', ['product_id' => $source->id, 'related_product_id' => $target->id]);
    $batch->update(['data' => [['sku' => $source->sku, 'related_products' => $later.',UNKNOWN']]]);

    $importer->linkBatch($batch);
    expect($source->refresh()->values['associations']['related_products'])->toBe([$later])
        ->and($batch->jobTrack->fresh()->errors_count)->toBeGreaterThan(0);
    $this->assertDatabaseHas('product_associations', ['product_id' => $source->id, 'related_product_id' => $target->id]);
});
