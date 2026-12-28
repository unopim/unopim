<?php

use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\User\Http\Middleware\Bouncer;

beforeEach(function (): void {
    $this->loginAsAdmin();

    $this->family = AttributeFamily::factory()->create();
});

it('rejects an attribute family deleted in another tab with a validation error', function (): void {
    $this->deleteJson(route('admin.catalog.families.delete', ['id' => $this->family->id]))
        ->assertOk();

    $this->postJson(route('admin.catalog.products.store'), [
        'sku'                 => 'stale-family-sku',
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => $this->family->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'attribute_family_id' => trans('validation.exists', [
                'attribute' => trans('admin::app.catalog.products.index.create.family'),
            ]),
        ]);

    $this->assertDatabaseMissing('products', ['sku' => 'stale-family-sku']);
});

it('rejects an attribute family id that is not a positive database integer', function (mixed $familyId): void {
    $this->postJson(route('admin.catalog.products.store'), [
        'sku'                 => 'bad-family-sku',
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => $familyId,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('attribute_family_id');

    $this->assertDatabaseMissing('products', ['sku' => 'bad-family-sku']);
})->with([
    'text'           => 'abc',
    'list'           => [[1]],
    'zero'           => 0,
    'negative'       => -1,
    'decimal'        => '1.5',
    'beyond int max' => '3000000000',
]);

it('rejects a sku that is already taken without creating a second product', function (): void {
    $product = Product::factory()->simple()->create();

    $productCount = Product::count();

    $this->postJson(route('admin.catalog.products.store'), [
        'sku'                 => $product->sku,
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => $this->family->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('sku');

    expect(Product::count())->toBe($productCount);
});

it('reports every missing field at once', function (): void {
    $this->postJson(route('admin.catalog.products.store'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['type', 'attribute_family_id', 'sku']);
});

it('rejects an unknown product type', function (): void {
    $this->postJson(route('admin.catalog.products.store'), [
        'sku'                 => 'bogus-type-sku',
        'type'                => 'bogus',
        'attribute_family_id' => $this->family->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'type' => trans('validation.in', [
                'attribute' => trans('admin::app.catalog.products.index.create.type'),
            ]),
        ]);

    $this->assertDatabaseMissing('products', ['sku' => 'bogus-type-sku']);
});

it('rejects an internal product type that the create modal does not offer', function (): void {
    $this->postJson(route('admin.catalog.products.store'), [
        'sku'                 => 'internal-type-sku',
        'type'                => ProductType::VariantGroup->value,
        'attribute_family_id' => $this->family->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('type');

    $this->assertDatabaseMissing('products', ['sku' => 'internal-type-sku']);
});

it('rejects a sku sent as an array', function (): void {
    $productCount = Product::count();

    $this->postJson(route('admin.catalog.products.store'), [
        'sku'                 => ['array-sku'],
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => $this->family->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'sku' => trans('validation.string', [
                'attribute' => trans('admin::app.catalog.products.index.create.sku'),
            ]),
        ]);

    expect(Product::count())->toBe($productCount);
});

it('still creates a product from valid data', function (): void {
    $this->postJson(route('admin.catalog.products.store'), [
        'sku'                 => 'valid-create-sku',
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => $this->family->id,
    ])
        ->assertOk()
        ->assertJsonPath('data.redirect_url', route('admin.catalog.products.edit', Product::where('sku', 'valid-create-sku')->value('id')));

    $this->assertDatabaseHas('products', [
        'sku'                 => 'valid-create-sku',
        'attribute_family_id' => $this->family->id,
    ]);
});

it('denies an admin without the create permission and creates nothing', function (): void {
    $this->loginWithPermissions(permissions: ['catalog', 'catalog.products']);

    $this->postJson(route('admin.catalog.products.store'), [
        'sku'                 => 'denied-create-sku',
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => $this->family->id,
    ])
        ->assertForbidden();

    $this->assertDatabaseMissing('products', ['sku' => 'denied-create-sku']);
});

it('denies in the form request itself with a translated message when the permission middleware is absent', function (): void {
    $this->loginWithPermissions(permissions: ['catalog', 'catalog.products']);

    $this->withoutMiddleware(Bouncer::class)
        ->postJson(route('admin.catalog.products.store'), [
            'sku'                 => 'denied-form-sku',
            'type'                => ProductType::Simple->value,
            'attribute_family_id' => $this->family->id,
        ])
        ->assertForbidden()
        ->assertJsonPath('message', trans('admin::app.common.unauthorized'));

    $this->assertDatabaseMissing('products', ['sku' => 'denied-form-sku']);
});
