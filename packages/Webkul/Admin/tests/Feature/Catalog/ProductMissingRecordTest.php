<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Event;
use Webkul\Product\Models\Product;

beforeEach(function (): void {
    $this->withoutMiddleware(PreventRequestForgery::class);

    $this->loginAsAdmin();
});

it('returns 404 when deleting a product that no longer exists', function (): void {
    $product = Product::factory()->simple()->create();

    $product->delete();

    Event::fake(['catalog.product.delete.before', 'catalog.product.delete.after']);

    $this->deleteJson(route('admin.catalog.products.delete', $product->id))
        ->assertNotFound()
        ->assertJson(['message' => trans('admin::app.catalog.products.not-found')]);

    Event::assertNotDispatched('catalog.product.delete.before');
    Event::assertNotDispatched('catalog.product.delete.after');
});
