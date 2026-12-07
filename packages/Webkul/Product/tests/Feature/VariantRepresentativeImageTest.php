<?php

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;

/**
 * Create a product holding the given image in the shared image attribute.
 */
function productWithImage(array $overrides = [], ?string $image = null): Product
{
    $product = Product::factory()->create($overrides);

    $product->values = ['common' => $image === null ? [] : ['image' => $image]];
    $product->save();

    return $product->refresh();
}

it('shows a child variant image on the parent when the parent has none', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value]);
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id], 'product/1/child.jpg');

    expect($child->getProductDisplayImage())->toBe('product/1/child.jpg');
    expect($parent->refresh()->getProductDisplayImage())->toBe('product/1/child.jpg');
});

it('walks down to a grandchild variant for the top level parent', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value]);
    $subParent = productWithImage(['type' => ProductType::Configurable->value, 'parent_id' => $parent->id]);
    $child = productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $subParent->id], 'product/2/grandchild.jpg');

    expect($subParent->refresh()->getProductDisplayImage())->toBe('product/2/grandchild.jpg');
    expect($parent->refresh()->getProductDisplayImage())->toBe('product/2/grandchild.jpg');
});

it('keeps the products own image ahead of any variant image', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value], 'product/3/parent.jpg');
    productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id], 'product/3/child.jpg');

    expect($parent->refresh()->getProductDisplayImage())->toBe('product/3/parent.jpg');
});

it('never writes the borrowed image back onto the parent values', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value]);
    productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $parent->id], 'product/4/child.jpg');

    $parent->refresh()->getProductDisplayImage();

    expect($parent->refresh()->values['common']['image'] ?? null)->toBeNull();
});

it('returns no display image for a product without any values', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $product = Product::factory()->create(['type' => ProductType::Simple->value]);

    $product->values = null;

    expect($product->getProductDisplayImage())->toBeNull();
});

it('stops looking for a variant image when stored parent ids form a cycle', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $first = productWithImage(['type' => ProductType::Configurable->value]);
    $second = productWithImage(['type' => ProductType::VariantGroup->value, 'parent_id' => $first->id]);

    $first->forceFill(['parent_id' => $second->id])->saveQuietly();

    expect($first->refresh()->getProductDisplayImage())->toBeNull();
});

it('reads the variants of a model without images in a few queries, not one per variant', function (): void {
    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $parent = productWithImage(['type' => ProductType::Configurable->value]);

    foreach (range(1, 30) as $index) {
        $subParent = productWithImage(['type' => ProductType::VariantGroup->value, 'parent_id' => $parent->id]);

        productWithImage(['type' => ProductType::Simple->value, 'parent_id' => $subParent->id]);
    }

    $parent->refresh();

    $imageAttributes = $parent->getImageAttributes();

    DB::enableQueryLog();

    $image = $parent->getProductDisplayImage('default', 'en_US', $imageAttributes);

    $queries = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($image)->toBeNull()
        ->and($queries)->toBeLessThan(10);
});
