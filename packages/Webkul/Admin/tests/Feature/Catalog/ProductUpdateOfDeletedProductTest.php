<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;

uses(DatabaseTransactions::class);

/**
 * Create a simple product in a new family.
 */
function createSimpleProductForDeletionTest(): Product
{
    $family = AttributeFamily::factory()->create();

    return Product::factory()->create([
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => $family->id,
    ]);
}

it('redirects to the product listing with a friendly message when editing an already deleted product', function (): void {
    $this->loginAsAdmin();

    $product = createSimpleProductForDeletionTest();

    $product->delete();

    $this->get(route('admin.catalog.products.edit', $product->id))
        ->assertRedirect(route('admin.catalog.products.index'))
        ->assertSessionHas('error', trans('admin::app.catalog.products.no-longer-exists'));
});

it('redirects to the product listing with a friendly message when saving an already deleted product', function (): void {
    $this->withoutMiddleware(PreventRequestForgery::class);

    $this->loginAsAdmin();

    $product = createSimpleProductForDeletionTest();

    $product->delete();

    $this->put(route('admin.catalog.products.update', $product->id), [
        'sku'    => $product->sku,
        'values' => [
            'common' => ['sku' => $product->sku],
        ],
    ])
        ->assertRedirect(route('admin.catalog.products.index'))
        ->assertSessionHas('error', trans('admin::app.catalog.products.no-longer-exists'));
});
