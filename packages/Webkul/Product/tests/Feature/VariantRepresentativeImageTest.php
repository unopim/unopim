<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Contracts\Product as ProductContract;
use Webkul\Product\Contracts\ProductImageFallbackResolver as ProductImageFallbackResolverContract;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\AssociationTypeRepository;
use Webkul\Product\Repositories\ProductAssociationRepository;
use Webkul\Product\Repositories\ProductRepository;

function productWithImage(array $overrides = [], ?string $image = null): Product
{
    $product = Product::factory()->create($overrides);

    $product->values = ['common' => $image === null ? [] : ['image' => $image]];
    $product->save();

    return $product->refresh();
}

it('shows a child variant image on the parent when the parent has none', function () {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value]);
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id], 'product/1/child.jpg');

    expect($child->getProductDisplayImage())->toBe('product/1/child.jpg');
    expect($parent->refresh()->getProductDisplayImage())->toBe('product/1/child.jpg');
});

it('walks down to a grandchild variant for the top level parent', function () {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value]);
    $subParent = productWithImage(['type' => ProductType::Configurable->value, 'parent_id' => $parent->id]);
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $subParent->id], 'product/2/grandchild.jpg');

    expect($subParent->refresh()->getProductDisplayImage())->toBe('product/2/grandchild.jpg');
    expect($parent->refresh()->getProductDisplayImage())->toBe('product/2/grandchild.jpg');
});

it('keeps the products own image ahead of any variant image', function () {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/3/parent.jpg');
    productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id], 'product/3/child.jpg');

    expect($parent->refresh()->getProductDisplayImage())->toBe('product/3/parent.jpg');
});

it('never writes the borrowed image back onto the parent values', function () {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value]);
    productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id], 'product/4/child.jpg');

    $parent->refresh()->getProductDisplayImage();

    expect($parent->refresh()->values['common']['image'] ?? null)->toBeNull();
});

it('shows a configurable parents own image on a child with none of its own', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/5/parent.jpg');
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    expect($child->getProductDisplayImage())->toBe('product/5/parent.jpg');
});

it('prefers its own image over an inherited parent image', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/6/parent.jpg');
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id], 'product/6/child.jpg');

    expect($child->getProductDisplayImage())->toBe('product/6/child.jpg');
});

it('walks up through a sub-configurable to the top level parents own image', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/7/parent.jpg');
    $subParent = productWithImage(['type' => ProductType::Configurable->value, 'parent_id' => $parent->id]);
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $subParent->id]);

    expect($child->getProductDisplayImage())->toBe('product/7/parent.jpg');
});

it('prefers a sibling variants own image over a top level parents generic image', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/10/parent.jpg');
    $subParent = productWithImage(['type' => ProductType::Configurable->value, 'parent_id' => $parent->id]);
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $subParent->id], 'product/10/child.jpg');

    expect($subParent->refresh()->getProductDisplayImage())->toBe('product/10/child.jpg');
});

it('never writes an inherited parent image back onto the childs own values', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/8/parent.jpg');
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    $child->getProductDisplayImage();

    expect($child->refresh()->values['common']['image'] ?? null)->toBeNull();
});

it('returns null from normalizeWithImage when nothing is bound and no image exists', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $product = productWithImage(['type' => ProductType::Simple->value]);

    expect($product->normalizeWithImage()['image'])->toBeNull();
});

it('asks the bound fallback resolver only when no classic image was found', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    app()->bind(ProductImageFallbackResolverContract::class, fn (): ProductImageFallbackResolverContract => new class implements ProductImageFallbackResolverContract
    {
        public function resolveFallbackUrl(ProductContract $product, ?string $currentChannelCode = null, ?string $currentLocaleCode = null): ?string
        {
            return 'https://dam.example.test/assets/'.$product->id.'/thumbnail';
        }
    });

    $withoutImage = productWithImage(['type' => ProductType::Simple->value]);
    $withImage = productWithImage(['type' => ProductType::Simple->value], 'product/9/own.jpg');

    expect($withoutImage->normalizeWithImage()['image'])->toBe('https://dam.example.test/assets/'.$withoutImage->id.'/thumbnail');
    expect($withImage->normalizeWithImage()['image'])->toBe(Storage::url('product/9/own.jpg'));
});

it('does not ask the bound fallback resolver when a parent image is inherited', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    app()->bind(ProductImageFallbackResolverContract::class, fn (): ProductImageFallbackResolverContract => new class implements ProductImageFallbackResolverContract
    {
        public function resolveFallbackUrl(ProductContract $product, ?string $currentChannelCode = null, ?string $currentLocaleCode = null): ?string
        {
            throw new RuntimeException('Fallback resolver should not be asked when an inherited image was found.');
        }
    });

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/11/parent.jpg');
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    expect($child->normalizeWithImage()['image'])->toBe(Storage::url('product/11/parent.jpg'));
});

it('inherits a channel scoped image only for the channel it is set on', function (): void {
    $attribute = Attribute::factory()->create(['code' => 'scoped_image', 'type' => 'image', 'value_per_channel' => 1]);

    $parent = Product::factory()->create(['type' => ProductType::Configurable->value]);
    $parent->values = ['channel_specific' => ['default' => ['scoped_image' => 'product/13/parent.jpg']]];
    $parent->save();

    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    expect($child->getProductDisplayImage('default', 'en_US', collect([$attribute])))->toBe('product/13/parent.jpg')
        ->and($child->getProductDisplayImage('other', 'en_US', collect([$attribute])))->toBeNull();
});

it('resolves the display image url through the fallback resolver only when nothing is inherited', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    app()->bind(ProductImageFallbackResolverContract::class, fn (): ProductImageFallbackResolverContract => new class implements ProductImageFallbackResolverContract
    {
        public function resolveFallbackUrl(ProductContract $product, ?string $currentChannelCode = null, ?string $currentLocaleCode = null): ?string
        {
            return 'https://dam.example.test/assets/'.$product->id;
        }
    });

    $parent = productWithImage(['type' => ProductType::Configurable->value]);
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    expect($child->getDisplayImageUrl())->toBe('https://dam.example.test/assets/'.$child->id);

    $parent->values = ['common' => ['image' => 'product/14/parent.jpg']];
    $parent->save();

    expect($child->refresh()->getDisplayImageUrl())->toBe(Storage::url('product/14/parent.jpg'));
});

/**
 * @param  Closure(): void  $callback
 * @return array<int, string>
 */
function queriesDuring(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $callback();

    $queries = array_column(DB::getQueryLog(), 'query');

    DB::disableQueryLog();

    return $queries;
}

it('adds no query per row when the picker lists children that inherit an image', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/15/parent.jpg');

    $children = fn (int $count): array => collect(range(1, $count))
        ->map(fn (int $index): int => productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id])->id)
        ->all();

    $render = function (array $ids): void {
        [$query] = app(ProductRepository::class)->queryBuilderFromDatabase(['ids' => $ids]);

        foreach ($query->paginate(50) as $product) {
            expect($product->normalizeWithImage()['image'])->toBe(Storage::url('product/15/parent.jpg'));
        }
    };

    $few = $children(2);
    $many = [...$few, ...$children(4)];

    $render($few);

    expect(queriesDuring(fn (): mixed => $render($many)))->toHaveCount(count(queriesDuring(fn (): mixed => $render($few))));
});

it('adds no query per link when the association links show children that inherit an image', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/16/parent.jpg');
    $source = productWithImage(['type' => ProductType::Simple->value]);
    $typeId = app(AssociationTypeRepository::class)->findByCode('related_products')->id;
    $repository = app(ProductAssociationRepository::class);

    $link = function (int $count) use ($parent, $source, $typeId, $repository): void {
        foreach (range(1, $count) as $position) {
            $related = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

            $repository->upsertLink($source->id, $typeId, $related->id, $position, null);
        }
    };

    $render = function () use ($source, $repository): void {
        foreach ($repository->getLinksForProduct($source->id) as $linkRow) {
            expect($linkRow->relatedProduct->normalizeWithImage()['image'])->toBe(Storage::url('product/16/parent.jpg'));
        }
    };

    $link(4);

    $lazyAncestorLoads = array_filter(
        queriesDuring($render),
        fn (string $query): bool => str_contains(str_replace(['`', '"'], '', $query), 'from products where products.id = ?'),
    );

    expect($lazyAncestorLoads)->toBe([]);
});
