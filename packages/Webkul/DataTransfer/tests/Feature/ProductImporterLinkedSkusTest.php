<?php

use Webkul\DataTransfer\Helpers\Importers\Product\AssociationTargets;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Models\JobTrackBatch;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductAssociation;
use Webkul\Product\Repositories\ProductRepository;

it('keeps forward references beyond the first lookup window without growing source SKU storage', function (): void {
    $source = Product::factory()->simple()->create();
    $target = Product::factory()->simple()->create();
    $cell = implode(',', [...array_map(fn (int $i): string => "missing-{$i}", range(1, 1000)), $target->sku]);
    $batch = JobTrackBatch::factory()->create([
        'summary' => ['source_lines' => [7]],
        'data'    => [['sku' => $source->sku, 'related_products' => $cell]],
    ]);
    $importer = app(Importer::class);
    $importer->linkBatch($batch);

    $storage = (new ReflectionProperty($importer, 'skuStorage'))->getValue($importer);
    expect($storage->has($target->sku))->toBeFalse()
        ->and($source->fresh()->values['associations']['related_products'])->toBe([$target->sku])
        ->and($batch->fresh()->summary['link_issues'][0])->toMatchArray(['line' => 7, 'missing' => 'missing-1']);
});

it('releases each window of disjoint catalog targets and caps the lookup parameters', function (): void {
    $resolver = new class(app(ProductRepository::class)) extends AssociationTargets
    {
        public int $largestLookup = 0;

        protected function catalogAssociationSkus(array $pending): array
        {
            $this->largestLookup = max($this->largestLookup, count($pending));

            return $pending;
        }
    };
    $rows = [];
    foreach (range(1, 4) as $number) {
        $skus = array_map(fn (int $i): string => str_repeat('X', 64)."-{$number}-{$i}", range(1, 1100));
        $rows[] = ['sku' => "parent-{$number}", 'related_products' => implode(',', $skus)];
    }

    $processed = 0;
    foreach ($resolver->rows($rows) as [$row, $known]) {
        expect(count($known))->toBe(1100)
            ->and(array_keys($known))->toBe(explode(',', $row['related_products']));
        $processed++;
    }
    expect($processed)->toBe(4)->and($resolver->largestLookup)->toBe(1000);
});

it('continues linking after an absent source and records its original line once across retries', function (): void {
    $saved = Product::factory()->simple()->create();
    $target = Product::factory()->simple()->create();
    $batch = JobTrackBatch::factory()->create([
        'summary' => ['source_lines' => [9, 3]],
        'data'    => [
            ['sku' => 'skipped-variant', 'related_products' => $target->sku],
            ['sku' => $saved->sku, 'cross_sells' => $target->sku],
        ],
    ]);

    $importer = app(Importer::class);
    $importer->linkBatch($batch);
    $importer->linkBatch($batch->fresh());
    expect($saved->fresh()->values['associations']['cross_sells'])->toBe([$target->sku])
        ->and($batch->fresh()->summary['link_issues'])->toHaveCount(1)
        ->and($batch->fresh()->summary['link_issues'][0])->toMatchArray(['line' => 9, 'source_missing' => true])
        ->and($batch->jobTrack->fresh()->errors_count)->toBe(1);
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
    Product::factory()->simple()->create(['sku' => 'UNKNOWN']);
    $importer->linkBatch($batch->fresh());
    expect($batch->refresh()->summary['link_issues'])->toBe([])
        ->and($batch->jobTrack->fresh()->errors_count)->toBe(0);

});
