<?php

use Webkul\Product\Type\Simple;

it('does not offer internal product types on the create page', function (): void {
    $this->loginAsAdmin();

    $this->get(route('admin.catalog.products.index'))
        ->assertOk()
        ->assertDontSee('product::app.type.variant-group')
        ->assertDontSee(e(trans('product::app.type.variant-group')));
});

it('labels the create form identifier from each product type config', function (): void {
    $this->loginAsAdmin();

    $this->get(route('admin.catalog.products.index'))
        ->assertOk()
        ->assertSee('"configurable":'.json_encode(trans('product::app.identifier.code')), false)
        ->assertSee('"simple":'.json_encode(trans('admin::app.catalog.products.index.create.sku')), false);
});

it('lets a product type registered by a package declare its own identifier label', function (): void {
    config(['product_types.bundle' => [
        'key'              => 'bundle',
        'name'             => 'Bundle',
        'class'            => Simple::class,
        'sort'             => 4,
        'identifier_label' => 'Bundle code',
    ]]);

    $this->loginAsAdmin();

    $this->get(route('admin.catalog.products.index'))
        ->assertOk()
        ->assertSee('"bundle":"Bundle code"', false);
});
