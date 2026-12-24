<?php

use Illuminate\Support\Collection;
use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Contracts\DisplayImageResolver;
use Webkul\Product\Contracts\VariantWalker as VariantWalkerContract;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Services\ProductDisplayImage;
use Webkul\Product\Services\VariantWalker;

/**
 * Create a model with the given number of variants below it, each holding its sku in the values.
 *
 * @return array{0: Product, 1: Collection<int, Product>}
 */
function walkerModel(int $variants): array
{
    $model = Product::factory()->create(['type' => ProductType::Configurable->value]);

    $children = collect(range(1, $variants))->map(fn (): Product => Product::factory()->create([
        'type'      => ProductType::Simple->value,
        'parent_id' => $model->id,
    ]));

    return [$model, $children];
}

it('binds the variant walker and the display image resolver to their default services', function (): void {
    expect(app(VariantWalkerContract::class))->toBeInstanceOf(VariantWalker::class)
        ->and(app(DisplayImageResolver::class))->toBeInstanceOf(ProductDisplayImage::class);
});

it('returns the first variant the callback matches, nearest level first', function (): void {
    [$model, $children] = walkerModel(3);

    $grandchild = Product::factory()->create(['type' => ProductType::Simple->value, 'parent_id' => $children[0]->id]);

    $match = app(VariantWalkerContract::class)->first(
        $model,
        fn (Product $variant): ?int => in_array($variant->id, [$children[2]->id, $grandchild->id], true) ? $variant->id : null,
    );

    expect($match)->toBe($children[2]->id);
});

it('hands every chunk to the before chunk callback ahead of the matcher', function (): void {
    [$model, $children] = walkerModel(3);

    $seen = [];

    app(VariantWalkerContract::class)->first(
        $model,
        fn (Product $variant): null => null,
        function (Collection $variants) use (&$seen): void {
            $seen = [...$seen, ...$variants->pluck('id')->all()];
        },
    );

    expect($seen)->toEqualCanonicalizing($children->pluck('id')->all());
});

it('lets a package tune the scan limit by extending the walker', function (): void {
    app()->bind(VariantWalkerContract::class, fn (): VariantWalker => new class extends VariantWalker
    {
        protected const SCAN_LIMIT = 2;
    });

    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    [$model, $children] = walkerModel(4);

    $last = $children->last();

    $last->values = ['common' => ['image' => 'product/walker/last.jpg']];
    $last->save();

    $visited = 0;

    app(VariantWalkerContract::class)->first($model, function (Product $variant) use (&$visited): null {
        $visited++;

        return null;
    });

    expect($visited)->toBeLessThan(4)
        ->and($model->refresh()->getProductDisplayImage())->toBeNull();
});

it('lets a package replace how the image that stands for a product is picked', function (): void {
    $product = Product::factory()->simple()->create();

    app()->bind(DisplayImageResolver::class, fn (): DisplayImageResolver => new class(app(ProductDisplayImage::class)) implements DisplayImageResolver
    {
        public function __construct(
            protected ProductDisplayImage $default
        ) {}

        public function types(): array
        {
            return $this->default->types();
        }

        public function attributes(Product $product): Collection
        {
            return $this->default->attributes($product);
        }

        public function candidates(Product $product, string $channel, string $locale, ?Collection $attributes = null): array
        {
            return [['code' => 'cdn', 'url' => 'https://cdn.test/'.$product->sku.'.jpg']];
        }

        public function url(Product $product, string $channel, string $locale, ?Collection $attributes = null): ?string
        {
            return 'https://cdn.test/'.$product->sku.'.jpg';
        }

        public function variantUrl(Product $product, string $channel, string $locale, ?Collection $attributes = null): ?string
        {
            return null;
        }
    });

    expect($product->normalizeWithImage()['image'])->toBe('https://cdn.test/'.$product->sku.'.jpg');
});
