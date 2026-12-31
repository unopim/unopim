<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

it('rolls back the whole chunk when a status update fails part way through', function () {
    $products = Product::factory()->simple()->count(3)->create(['status' => 0]);

    $afterEvents = 0;

    Event::listen('catalog.product.update.before', function ($productId) use ($products): void {
        if ($productId === $products[1]->id) {
            throw new RuntimeException('Listener failed.');
        }
    });

    Event::listen('catalog.product.update.after', function () use (&$afterEvents): void {
        $afterEvents++;
    });

    expect(fn () => app(ProductRepository::class)->massUpdateStatus($products->pluck('id')->all(), true))
        ->toThrow(RuntimeException::class, 'Listener failed.');

    expect(Product::whereIn('id', $products->pluck('id'))->pluck('status')->map(fn ($status) => (int) $status)->unique()->all())->toBe([0])
        ->and($afterEvents)->toBe(0);
});

it('rolls back the whole chunk and keeps product media when a mass delete fails part way through', function () {
    Storage::fake();

    $products = Product::factory()->simple()->count(3)->create();

    Storage::put('product/'.$products[0]->id.'/image.jpg', 'image');

    $afterEvents = 0;

    Event::listen('catalog.product.delete.before', function ($productId) use ($products): void {
        if ($productId === $products[1]->id) {
            throw new RuntimeException('Listener failed.');
        }
    });

    Event::listen('catalog.product.delete.after', function () use (&$afterEvents): void {
        $afterEvents++;
    });

    expect(fn () => app(ProductRepository::class)->massDelete($products->pluck('id')->all()))
        ->toThrow(RuntimeException::class, 'Listener failed.');

    expect(Product::whereIn('id', $products->pluck('id'))->count())->toBe(3)
        ->and($afterEvents)->toBe(0);

    Storage::assertExists('product/'.$products[0]->id.'/image.jpg');
});

it('removes product media once a mass delete commits', function () {
    Storage::fake();

    $product = Product::factory()->simple()->create();

    Storage::put('product/'.$product->id.'/image.jpg', 'image');

    app(ProductRepository::class)->massDelete([$product->id]);

    expect(Product::whereKey($product->id)->exists())->toBeFalse();

    Storage::assertMissing('product/'.$product->id.'/image.jpg');
});

it('loads product ids for a mass delete batch with one query', function (): void {
    $products = Product::factory()->simple()->count(3)->create();
    $productIds = array_reverse($products->modelKeys());
    $deletedIds = [];

    $missingId = ((int) Product::max('id')) + 1;

    Event::listen('catalog.product.delete.before', function (int $productId) use (&$deletedIds): void {
        $deletedIds[] = $productId;
    });

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        app(ProductRepository::class)->massDelete([
            ...$productIds,
            $productIds[1],
            $missingId,
        ]);

        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
    }

    $batchedLookupQueries = collect($queries)
        ->filter(function (array $query): bool {
            $sql = strtolower($query['query']);

            return str_starts_with(ltrim($sql), 'select')
                && str_contains($sql, 'products')
                && preg_match('/\bwhere\b.*\bid\b.*\bin\s*\(/', $sql) === 1;
        })
        ->count();

    $pointLookups = collect($queries)
        ->filter(fn (array $query): bool => preg_match('/^\s*select\b.*\bfrom\s+["`]?\w*products["`]?\s+where\b.*\bid["`]?\s*=\s*\?/i', $query['query']) === 1);

    expect($batchedLookupQueries)->toBe(1)
        ->and($pointLookups)->toHaveCount(count($productIds))
        ->and($deletedIds)->toBe($productIds)
        ->and(Product::whereIn('id', $productIds)->exists())->toBeFalse();
});

it('skips a variant already deleted by its parent in the same mass delete batch', function (): void {
    Storage::fake();

    $parent = Product::factory()->configurable()->create();
    $variant = Product::factory()->simple()->create(['parent_id' => $parent->id]);
    $unrelated = Product::factory()->simple()->create();
    $productIds = [$parent->id, $variant->id, $unrelated->id];

    $beforeIds = [];
    $afterIds = [];

    Event::listen('catalog.product.delete.before', function (int $productId) use (&$beforeIds): void {
        $beforeIds[] = $productId;
    });

    Event::listen('catalog.product.delete.after', function (int $productId) use (&$afterIds): void {
        $afterIds[] = $productId;
    });

    app(ProductRepository::class)->massDelete($productIds);

    expect(Product::whereIn('id', $productIds)->exists())->toBeFalse()
        ->and($beforeIds)->toBe([$parent->id, $unrelated->id])
        ->and($afterIds)->toBe([$parent->id, $unrelated->id]);
});

it('fires the after events of a mass action only once its chunk has committed', function () {
    $products = Product::factory()->simple()->count(2)->create(['status' => 0]);

    $baseLevel = DB::transactionLevel();
    $levels = [];

    Event::listen('catalog.product.update.after', function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    });

    Event::listen('catalog.product.delete.after', function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    });

    app(ProductRepository::class)->massUpdateStatus($products->pluck('id')->all(), true);
    app(ProductRepository::class)->massDelete($products->pluck('id')->all());

    expect($levels)->toBe(array_fill(0, 4, $baseLevel));
});
