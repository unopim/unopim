<?php

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Core\Models\Locale;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Task 6 / Gap 1 (AdminApi programmatic path):
 *
 * `ProductController::updateProduct()` and `::patchProduct()` persist product
 * `values` directly on the Eloquent model (`$product->update($data)` /
 * `$product->saveOrFail()`), bypassing `AbstractType::update()` entirely.
 * That means the `syncAssociationLinks()` dual-write introduced in Task 4
 * never ran for API-driven saves. These tests prove the `product_associations`
 * link table is now mirrored for the REST create/update/patch paths too.
 */
beforeEach(function () {
    $this->headers = $this->getAuthenticationHeaders();
});

function assertAssociationLinkExists(int $productId, string $typeCode, int $relatedProductId): void
{
    expect(
        DB::table('product_associations')
            ->join('association_types', 'association_types.id', '=', 'product_associations.association_type_id')
            ->where('product_associations.product_id', $productId)
            ->where('association_types.code', $typeCode)
            ->where('product_associations.related_product_id', $relatedProductId)
            ->exists()
    )->toBeTrue("Expected a product_associations row for product {$productId}, type {$typeCode}, related {$relatedProductId}.");
}

/**
 * Create a product with an English and German value for one per-locale attribute.
 *
 * @return array{0: Product, 1: AttributeFamily, 2: Attribute}
 */
function apiLocaleAssociationProduct(): array
{
    Locale::where('code', 'de_DE')->update(['status' => 1]);

    DB::table('channel_locales')->insertOrIgnore([
        'channel_id' => core()->getDefaultChannel()->id,
        'locale_id'  => Locale::where('code', 'de_DE')->value('id'),
    ]);

    $family = AttributeFamily::where('code', 'default')->firstOrFail();

    $attribute = Attribute::factory()->create([
        'type'              => 'text',
        'value_per_locale'  => true,
        'value_per_channel' => false,
    ]);

    $family->attributeFamilyGroupMappings->firstOrFail()->customAttributes()->attach($attribute);

    $product = Product::factory()->simple()->create();

    $values = $product->values ?? [];
    $values['common']['sku'] = $product->sku;
    $values['locale_specific']['en_US'][$attribute->code] = 'English';
    $values['locale_specific']['de_DE'][$attribute->code] = 'Alt';

    DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

    return [$product->fresh(), $family, $attribute];
}

it('dual-writes associations to the link table via the PUT update API', function () {
    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);
    $attribute = Attribute::factory()->create(['value_per_locale' => false, 'value_per_channel' => false, 'type' => 'text']);
    $family->first()->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $related = Product::factory()->simple()->create();
    $upSell = Product::factory()->simple()->create();
    $crossSell = Product::factory()->simple()->create();

    $updatedProduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'associations' => [
                'related_products' => [$related->sku],
                'up_sells'         => [$upSell->sku],
                'cross_sells'      => [$crossSell->sku],
            ],
        ],
    ];

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.products.update', ['code' => $updatedProduct['sku']]), $updatedProduct)
        ->assertStatus(200)
        ->assertJsonFragment(['success' => true]);

    expect(DB::table('product_associations')->where('product_id', $product->id)->count())->toBe(3);

    assertAssociationLinkExists($product->id, 'related_products', $related->id);
    assertAssociationLinkExists($product->id, 'up_sells', $upSell->id);
    assertAssociationLinkExists($product->id, 'cross_sells', $crossSell->id);
});

it('dual-writes associations to the link table via the POST store (create) API', function () {
    $family = AttributeFamily::first();

    $related = Product::factory()->simple()->create();

    $sku = 'API-CREATE-'.uniqid();

    $payload = [
        'sku'    => $sku,
        'parent' => null,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku' => $sku,
            ],
            'associations' => [
                'related_products' => [$related->sku],
            ],
        ],
    ];

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), $payload)
        ->assertStatus(201)
        ->assertJsonFragment(['success' => true]);

    $created = Product::where('sku', $sku)->firstOrFail();

    expect(DB::table('product_associations')->where('product_id', $created->id)->count())->toBe(1);

    assertAssociationLinkExists($created->id, 'related_products', $related->id);
});

it('dual-writes associations to the link table via the PATCH partial update API', function () {
    $product = Product::factory()->simple()->create();
    $family = AttributeFamily::where('id', $product->attribute_family_id)->first();
    $attribute = Attribute::factory()->create(['value_per_locale' => false, 'value_per_channel' => false, 'type' => 'text']);
    $family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $related = Product::factory()->simple()->create();

    $updatedProductData = [
        'parent' => null,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'associations' => [
                'related_products' => [$related->sku],
            ],
        ],
    ];

    $this->withHeaders($this->headers)
        ->json('PATCH', route('admin.api.products.patch', ['sku' => $product->sku]), $updatedProductData)
        ->assertStatus(200)
        ->assertJsonFragment(['success' => true]);

    expect(DB::table('product_associations')->where('product_id', $product->id)->count())->toBe(1);

    assertAssociationLinkExists($product->id, 'related_products', $related->id);
});

it('keeps association links when an API update writes one locale without associations', function () {
    [$product, $family, $attribute] = apiLocaleAssociationProduct();

    $related = Product::factory()->simple()->create();

    app(ProductRepository::class)->update(['related_products' => [$related->sku]], $product->id);

    $values = $product->fresh()->values;
    unset($values['associations']);
    DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

    $this->withHeaders($this->headers)
        ->json('PATCH', route('admin.api.products.patch', ['sku' => $product->sku]), [
            'values' => [
                'common' => [
                    'sku' => $product->sku,
                ],
                'locale_specific' => [
                    'de_DE' => [$attribute->code => 'Deutsch'],
                ],
            ],
        ])
        ->assertStatus(200)
        ->assertJsonFragment(['success' => true]);

    $fresh = $product->fresh();

    expect($fresh->values['locale_specific']['de_DE'][$attribute->code] ?? null)->toBe('Deutsch')
        ->and($fresh->values['locale_specific']['en_US'][$attribute->code] ?? null)->toBe('English');

    assertAssociationLinkExists($product->id, 'related_products', $related->id);
});

it('updates one locale and supplied associations through the API', function () {
    [$product, $family, $attribute] = apiLocaleAssociationProduct();

    $oldRelated = Product::factory()->simple()->create();
    $newRelated = Product::factory()->simple()->create();

    app(ProductRepository::class)->update(['related_products' => [$oldRelated->sku]], $product->id);

    $this->withHeaders($this->headers)
        ->json('PATCH', route('admin.api.products.patch', ['sku' => $product->sku]), [
            'values' => [
                'common' => [
                    'sku' => $product->sku,
                ],
                'locale_specific' => [
                    'de_DE' => [$attribute->code => 'Deutsch'],
                ],
                'associations' => [
                    'related_products' => [$newRelated->sku],
                ],
            ],
        ])
        ->assertStatus(200)
        ->assertJsonFragment(['success' => true]);

    $fresh = $product->fresh();

    expect($fresh->values['locale_specific']['de_DE'][$attribute->code] ?? null)->toBe('Deutsch')
        ->and($fresh->values['locale_specific']['en_US'][$attribute->code] ?? null)->toBe('English');

    expect(DB::table('product_associations')->where('product_id', $product->id)->count())->toBe(1);

    assertAssociationLinkExists($product->id, 'related_products', $newRelated->id);
});
