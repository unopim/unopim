<?php

use Webkul\Product\Models\Product;

it('denies the product completeness score to a role without product edit permission', function () {
    $product = Product::factory()->simple()->create();

    $this->loginWithPermissions(permissions: ['dashboard', 'catalog', 'catalog.products']);

    $this->getJson(route('admin.catalog.products.completeness', $product->id))->assertForbidden();
});

it('serves the product completeness score to a role with product edit permission', function () {
    $product = Product::factory()->simple()->create();

    $this->loginWithPermissions(permissions: ['dashboard', 'catalog', 'catalog.products', 'catalog.products.edit']);

    $this->getJson(route('admin.catalog.products.completeness', $product->id))->assertOk();
});
