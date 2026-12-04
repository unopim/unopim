<?php

use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;

it('keeps the channel and locale bar and the side rail sticky on the product edit page', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->create(['type' => ProductType::Simple->value]);

    $content = $this->get(route('admin.catalog.products.edit', $product->id))
        ->assertOk()
        ->getContent();

    expect($content)->toContain('js-sticky-scope-bar sticky')
        ->and($content)->toContain('top-[var(--product-scope-top,0px)]')
        ->and($content)->toContain(':sticky="true"')
        ->and($content)->toContain('--side-rail-top')
        ->and($content)->toContain('data-attribute-group-header')
        ->and($content)->toContain('top-[var(--product-group-top,0px)]');
});

it('leaves the side rail unsticky unless a page asks for it', function (): void {
    $html = (string) $this->blade('<x-admin::layouts.side-rail />');

    expect($html)->toContain(':sticky="false"');
});

it('keeps the built in collapse toggle on a side rail that does not ask for an outside one', function (): void {
    $html = (string) $this->blade('<x-admin::layouts.side-rail />');

    expect($html)->toContain(':external-toggle="false"');
});

it('puts the side rail collapse toggle in the scope bar so the scrolling rail never covers it', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->simple()->create();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    $bar = substr($content, strpos($content, 'js-sticky-scope-bar'), strpos($content, ':external-toggle="true"') - strpos($content, 'js-sticky-scope-bar'));

    expect($content)->toContain(':external-toggle="true"')
        ->and($bar)->toContain('<v-side-rail-toggle')
        ->and($content)->toContain("'xl:z-[998]': sticky && ! externalToggle");
});

it('scrolls the product form and the side rail as separate panes on wide screens', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->simple()->create();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    expect($content)->toContain('js-product-panes')
        ->and($content)->toContain('xl:h-[var(--product-pane-height,auto)]')
        ->and($content)->toMatch('/class="left-column[^"]*xl:max-h-full xl:overflow-y-auto"\s+data-product-form-pane/')
        ->and($content)->toContain("window.matchMedia('(min-width: 1280px)')")
        ->and($content)->toContain('unsaved-bar-open');
});

it('renders a side rail toggle for the given storage key', function (): void {
    $html = (string) $this->blade('<x-admin::layouts.side-rail.toggle storage-key="custom-rail" />');

    expect($html)->toContain('<v-side-rail-toggle')
        ->and($html)->toContain('storage-key="custom-rail"');
});

it('offers duplicate and delete in the product edit more menu', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->simple()->create();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    expect($content)->toContain('data-product-duplicate')
        ->and($content)->toContain('data-product-delete')
        ->and($content)->toContain(route('admin.catalog.products.delete', $product->id));
});

it('opens the more menu on the page body so the side rail collapse toggle stays visible', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->simple()->create();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    expect($content)->toMatch('/<Teleport to="body">\s*<div\s+v-if="isOpen"\s+ref="menu"/')
        ->and($content)->toContain('data-product-more-menu')
        ->and($content)->not->toContain("bar.style.zIndex = open ? '10000' : ''");
});

it('hides duplicate and delete in the product edit more menu from roles without those permissions', function (): void {
    $this->loginWithPermissions(permissions: ['catalog', 'catalog.products', 'catalog.products.edit']);

    $product = Product::factory()->simple()->create();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    expect($content)->not->toContain('data-product-duplicate')
        ->and($content)->not->toContain('data-product-delete');
});

it('offers only the more menu item the role is allowed to use', function (): void {
    $this->loginWithPermissions(permissions: ['catalog', 'catalog.products', 'catalog.products.edit', 'catalog.products.copy']);

    $product = Product::factory()->simple()->create();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    expect($content)->toContain('data-product-duplicate')
        ->and($content)->not->toContain('data-product-delete');
});

it('keeps the channel and locale when a product is duplicated from its edit page', function (): void {
    $this->loginAsAdmin();

    $product = seedRequiredProductValues(Product::factory()->simple()->create());

    $response = $this->postJson(route('admin.catalog.products.copy', [
        'id'      => $product->id,
        'channel' => 'default',
        'locale'  => 'en_US',
    ]))->assertOk();

    expect($response->json('redirect_url'))->toContain('channel=default')
        ->and($response->json('redirect_url'))->toContain('locale=en_US');
});
