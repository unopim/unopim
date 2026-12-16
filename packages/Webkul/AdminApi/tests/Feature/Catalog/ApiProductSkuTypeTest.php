<?php

use Illuminate\Testing\TestResponse;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Models\Product;

beforeEach(function (): void {
    $this->headers = $this->getAuthenticationHeaders();

    $this->family = AttributeFamily::first();
});

/**
 * Send a product create carrying the given SKU to one of the create endpoints.
 */
function createApiProductWithSku(object $test, string $route, mixed $sku): TestResponse
{
    return $test->withHeaders($test->headers)->postJson(route($route), [
        'parent'           => null,
        'family'           => $test->family->code,
        'super_attributes' => ['color'],
        'values'           => ['common' => ['sku' => $sku]],
    ]);
}

/**
 * Send a product update carrying the given SKU to one of the PUT or PATCH endpoints.
 */
function updateApiProductWithSku(object $test, string $method, string $route, Product $product, mixed $sku): TestResponse
{
    return $test->withHeaders($test->headers)->json($method, route($route, $product->sku), [
        'family' => $product->attribute_family->code,
        'values' => ['common' => ['sku' => $sku]],
    ]);
}

dataset('array skus', [
    'list'   => [['array-sku']],
    'nested' => [['a' => ['array-sku']]],
]);

dataset('create endpoints', [
    'simple'       => ['admin.api.products.store'],
    'configurable' => ['admin.api.configurable_products.store'],
]);

dataset('update endpoints', [
    'simple put'         => ['PUT', 'admin.api.products.update', 'simple', 'values.common.sku'],
    'simple patch'       => ['PATCH', 'admin.api.products.patch', 'simple', 'common.sku'],
    'configurable put'   => ['PUT', 'admin.api.configurable_products.update', 'configurable', 'values.common.sku'],
    'configurable patch' => ['PATCH', 'admin.api.configurable_products.patch', 'configurable', 'common.sku'],
]);

it('rejects an array sku on create without creating a product', function (string $route, array $sku): void {
    $productCount = Product::count();

    createApiProductWithSku($this, $route, $sku)
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrorFor('values.common.sku');

    expect(Product::count())->toBe($productCount);
})->with('create endpoints')->with('array skus');

it('accepts a numeric sku on create', function (string $route): void {
    createApiProductWithSku($this, $route, 12345678)->assertCreated();

    $this->assertDatabaseHas('products', ['sku' => '12345678']);
})->with('create endpoints');

it('rejects an array sku on update and keeps the product unchanged', function (string $method, string $route, string $type, string $errorKey, array $sku): void {
    $product = Product::factory()->{$type}()->create()->refresh();

    updateApiProductWithSku($this, $method, $route, $product, $sku)
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrorFor($errorKey);

    expect($product->fresh()->only(['sku', 'values']))->toEqual($product->only(['sku', 'values']));
})->with('update endpoints')->with('array skus');

it('accepts a numeric sku on update', function (string $method, string $route, string $type): void {
    $product = Product::factory()->{$type}()->create();

    updateApiProductWithSku($this, $method, $route, $product, 12345678)->assertOk();
})->with('update endpoints');

it('rejects an array sku inside the variants of a configurable create', function (array $sku): void {
    $this->withHeaders($this->headers)->postJson(route('admin.api.configurable_products.store'), [
        'family'           => $this->family->code,
        'super_attributes' => ['color'],
        'values'           => ['common' => ['sku' => 'array-variant-parent']],
        'variants'         => [['sku' => $sku, 'attributes' => ['color' => 'red']]],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrorFor('variants.0.sku');

    $this->assertDatabaseMissing('products', ['sku' => 'array-variant-parent']);
})->with('array skus');
