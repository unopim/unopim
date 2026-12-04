<?php

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeGroup;
use Webkul\Product\Models\Product;

/**
 * Create a family holding the given attributes in one group, as the edit form submits them.
 *
 * @param  array<int, Attribute>  $attributes
 * @return array{0: AttributeFamily, 1: array<string, mixed>}
 */
function productDisplayFamily(array $attributes): array
{
    $family = AttributeFamily::factory()->create(['code' => 'pdf_'.Str::lower(Str::random(8))]);

    $group = AttributeGroup::factory()->create();

    $sku = Attribute::where('code', 'sku')->first();

    $payload = [
        'code'             => $family->code,
        'attribute_groups' => [
            $group->id => [
                'attribute_groups_mapping' => null,
                'position'                 => 1,
                'custom_attributes'        => collect([$sku, ...$attributes])->values()->map(fn (Attribute $attribute, int $index): array => [
                    'id'       => $attribute->id,
                    'position' => $index + 1,
                ])->all(),
            ],
        ],
    ];

    test()->put(route('admin.catalog.families.update', $family->id), $payload)->assertRedirect();

    return [$family->refresh(), $payload];
}

/**
 * Create an attribute of the given type that holds one value for every channel and locale.
 */
function productDisplayAttribute(string $type, array $overrides = []): Attribute
{
    return Attribute::factory()->create([
        'code'              => $type.'_'.Str::lower(Str::random(8)),
        'type'              => $type,
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        ...$overrides,
    ]);
}

beforeEach(function () {
    $this->loginAsAdmin();
});

it('saves the title and image attributes chosen for a family', function () {
    $title = productDisplayAttribute('text');
    $image = productDisplayAttribute('image');

    [$family, $payload] = productDisplayFamily([$title, $image]);

    $this->put(route('admin.catalog.families.update', $family->id), [
        ...$payload,
        'title_attribute_id' => $title->id,
        'image_attribute_id' => $image->id,
    ])->assertRedirect(route('admin.catalog.families.edit', $family->id))
        ->assertSessionHasNoErrors();

    expect((int) $family->refresh()->title_attribute_id)->toBe($title->id)
        ->and((int) $family->image_attribute_id)->toBe($image->id);

    $this->put(route('admin.catalog.families.update', $family->id), [
        ...$payload,
        'title_attribute_id' => '',
        'image_attribute_id' => '',
    ])->assertSessionHasNoErrors();

    expect($family->refresh()->title_attribute_id)->toBeNull()
        ->and($family->image_attribute_id)->toBeNull();
});

it('rejects a title or image attribute of the wrong type', function () {
    $image = productDisplayAttribute('image');
    $text = productDisplayAttribute('text');

    [$family, $payload] = productDisplayFamily([$image, $text]);

    $this->put(route('admin.catalog.families.update', $family->id), [
        ...$payload,
        'title_attribute_id' => $image->id,
        'image_attribute_id' => $text->id,
    ])->assertSessionHasErrors(['title_attribute_id', 'image_attribute_id']);

    expect($family->refresh()->title_attribute_id)->toBeNull();
});

it('offers only fitting family attributes in the product display fields', function () {
    $title = productDisplayAttribute('text');
    $image = productDisplayAttribute('image');
    $gallery = productDisplayAttribute('gallery');
    $price = productDisplayAttribute('price');

    [$family] = productDisplayFamily([$title, $image, $gallery, $price]);

    $view = $this->get(route('admin.catalog.families.edit', $family->id))->assertOk()->viewData('displayAttributeOptions');

    expect(collect($view['title'])->pluck('id')->all())->toContain($title->id)
        ->not->toContain($image->id)
        ->not->toContain($price->id)
        ->and(collect($view['image'])->pluck('id')->sort()->values()->all())->toBe(collect([$image->id, $gallery->id])->sort()->values()->all());

    expect($this->get(route('admin.catalog.families.edit', $family->id))->getContent())
        ->toContain('data-family-product-display')
        ->toContain(trans('admin::app.catalog.families.edit.product-display.title-attribute'));
});

it('clears the family setting when its attribute is deleted', function () {
    $title = productDisplayAttribute('text');

    [$family, $payload] = productDisplayFamily([$title]);

    $this->put(route('admin.catalog.families.update', $family->id), [...$payload, 'title_attribute_id' => $title->id]);

    $title->delete();

    expect($family->refresh()->title_attribute_id)->toBeNull();
});

it('shows the title attribute as the product heading with the sku beneath it', function () {
    $title = productDisplayAttribute('text', ['value_per_locale' => 1]);

    [$family, $payload] = productDisplayFamily([$title]);

    $this->put(route('admin.catalog.families.update', $family->id), [...$payload, 'title_attribute_id' => $title->id]);

    $product = Product::factory()->simple()->create(['attribute_family_id' => $family->id]);

    $product->values = [
        'common'          => ['sku' => $product->sku],
        'locale_specific' => ['en_US' => [$title->code => 'Linen Shirt']],
    ];
    $product->save();

    $english = $this->get(route('admin.catalog.products.edit', ['id' => $product->id, 'channel' => 'default', 'locale' => 'en_US']))->assertOk()->getContent();

    expect($english)->toMatch('/<h1[^>]*>\s*Linen Shirt\s*<\/h1>/')
        ->and($english)->toContain('data-product-header-sku');

    $untitled = Product::factory()->simple()->create(['attribute_family_id' => $family->id]);

    $untitled->values = [
        'common'          => ['sku' => $untitled->sku],
        'locale_specific' => ['fr_FR' => [$title->code => 'Chemise en lin']],
    ];
    $untitled->save();

    $fallback = $this->get(route('admin.catalog.products.edit', ['id' => $untitled->id, 'channel' => 'default', 'locale' => 'en_US']))->assertOk()->getContent();

    expect($fallback)->toMatch('/<h1[^>]*>\s*'.preg_quote($untitled->sku, '/').'\s*<\/h1>/')
        ->and($fallback)->not->toContain('data-product-header-sku');
});

it('shows the chosen image attribute before images placed above it on the form', function () {
    $first = productDisplayAttribute('image');
    $chosen = productDisplayAttribute('image');

    [$family, $payload] = productDisplayFamily([$first, $chosen]);

    $this->put(route('admin.catalog.families.update', $family->id), [...$payload, 'image_attribute_id' => $chosen->id]);

    $product = Product::factory()->simple()->create(['attribute_family_id' => $family->id]);

    $product->values = ['common' => [
        'sku'          => $product->sku,
        $first->code   => 'product/display/first.jpg',
        $chosen->code  => 'product/display/chosen.jpg',
    ]];
    $product->save();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    preg_match("/:initial-candidates='([^']*)'/", $content, $matches);

    $candidates = json_decode(html_entity_decode($matches[1] ?? '[]'), true);

    expect($candidates[0]['code'] ?? null)->toBe($chosen->code)
        ->and($content)->toContain('src="'.Storage::url('product/display/chosen.jpg').'"');
});
