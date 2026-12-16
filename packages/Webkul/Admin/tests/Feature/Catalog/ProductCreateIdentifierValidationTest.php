<?php

use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Type\Simple;

beforeEach(function (): void {
    $this->loginAsAdmin();

    $this->existingSku = Product::factory()->create()->sku;
});

it('names the identifier Code in the duplicate error of a configurable product', function (): void {
    $this->postJson(route('admin.catalog.products.store'), [
        'type'                => ProductType::Configurable->value,
        'attribute_family_id' => AttributeFamily::query()->value('id'),
        'sku'                 => $this->existingSku,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.sku.0', trans('validation.unique', ['attribute' => trans('product::app.identifier.code')]));
});

it('names the identifier SKU in the duplicate error of a simple product', function (): void {
    $this->postJson(route('admin.catalog.products.store'), [
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => AttributeFamily::query()->value('id'),
        'sku'                 => $this->existingSku,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.sku.0', trans('validation.unique', ['attribute' => trans('product::app.identifier.sku')]));
});

it('names the identifier with the label of a product type registered by a package', function (): void {
    config(['product_types.bundle' => [
        'key'              => 'bundle',
        'name'             => 'Bundle',
        'class'            => Simple::class,
        'sort'             => 4,
        'identifier_label' => 'Bundle code',
    ]]);

    $this->postJson(route('admin.catalog.products.store'), [
        'type'                => 'bundle',
        'attribute_family_id' => AttributeFamily::query()->value('id'),
        'sku'                 => '',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.sku.0', trans('validation.required', ['attribute' => 'Bundle code']));
});
