<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Attribute\Contracts\Attribute as AttributeContract;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeGroup;
use Webkul\Product\Contracts\DisplayImageSource;
use Webkul\Product\Contracts\PreloadsDisplayImages;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Services\ProductDisplayImage;

/**
 * Create a family whose groups and attributes sit at the given form positions.
 *
 * @param  array<int, array{position: int, attributes: array<int, array{0: Attribute, 1: int}>}>  $groups
 */
function displayImageFamily(array $groups): AttributeFamily
{
    $family = AttributeFamily::factory()->create(['code' => 'dif_'.Str::lower(Str::random(8))]);

    foreach ($groups as $group) {
        $family->familyGroups()->attach(AttributeGroup::factory()->create(), ['position' => $group['position']]);

        $mapping = $family->attributeFamilyGroupMappings()->latest('id')->first();

        foreach ($group['attributes'] as [$attribute, $position]) {
            $mapping->customAttributes()->attach($attribute, ['position' => $position]);
        }
    }

    return $family;
}

/**
 * Create a media attribute of the given type.
 */
function displayImageAttribute(string $type, array $overrides = []): Attribute
{
    return Attribute::factory()->create([
        'code'              => Str::lower($type).'_'.Str::lower(Str::random(8)),
        'type'              => $type,
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        ...$overrides,
    ]);
}

/**
 * Create a product of the family holding the given values.
 */
function displayImageProduct(AttributeFamily $family, array $values, array $overrides = []): Product
{
    $product = Product::factory()->create(['attribute_family_id' => $family->id, ...$overrides]);

    $product->values = $values;
    $product->save();

    return $product->refresh();
}

/**
 * Return the first resolved URL among the product's candidates.
 */
function displayImageUrl(Product $product, string $channel = 'default', string $locale = 'en_US'): ?string
{
    return collect(app(ProductDisplayImage::class)->candidates($product, $channel, $locale))->pluck('url')->filter()->first();
}

it('takes the image attribute that comes first on the family form, not the oldest one', function (): void {
    $older = displayImageAttribute('image');
    $newer = displayImageAttribute('image');

    $family = displayImageFamily([
        ['position' => 2, 'attributes' => [[$older, 1]]],
        ['position' => 1, 'attributes' => [[$newer, 1]]],
    ]);

    $product = displayImageProduct($family, ['common' => [
        $older->code => 'product/1/older.jpg',
        $newer->code => 'product/1/newer.jpg',
    ]]);

    expect(app(ProductDisplayImage::class)->attributes($product)->pluck('code')->all())->toBe([$newer->code, $older->code])
        ->and(displayImageUrl($product))->toBe(Storage::url('product/1/newer.jpg'))
        ->and($product->getProductDisplayImage('default', 'en_US'))->toBe('product/1/newer.jpg');
});

it('orders image attributes of one group by their position in the group', function (): void {
    $first = displayImageAttribute('image');
    $second = displayImageAttribute('image');

    $family = displayImageFamily([
        ['position' => 1, 'attributes' => [[$first, 5], [$second, 2]]],
    ]);

    $product = displayImageProduct($family, ['common' => [
        $first->code  => 'product/1/first.jpg',
        $second->code => 'product/1/second.jpg',
    ]]);

    expect(displayImageUrl($product))->toBe(Storage::url('product/1/second.jpg'));
});

it('falls back to the first gallery image when no image attribute has a value', function (): void {
    $image = displayImageAttribute('image');
    $gallery = displayImageAttribute('gallery');

    $family = displayImageFamily([
        ['position' => 1, 'attributes' => [[$gallery, 1], [$image, 2]]],
    ]);

    $product = displayImageProduct($family, ['common' => [
        $gallery->code => ['product/1/clip.mp4', 'product/1/gallery-front.png', 'product/1/gallery-back.png'],
    ]]);

    expect(app(ProductDisplayImage::class)->attributes($product)->pluck('code')->all())->toBe([$image->code, $gallery->code])
        ->and(displayImageUrl($product))->toBe(Storage::url('product/1/gallery-front.png'));
});

it('prefers an image attribute over a gallery placed above it on the form', function (): void {
    $gallery = displayImageAttribute('gallery');
    $image = displayImageAttribute('image');

    $family = displayImageFamily([
        ['position' => 1, 'attributes' => [[$gallery, 1], [$image, 2]]],
    ]);

    $product = displayImageProduct($family, ['common' => [
        $gallery->code => ['product/1/gallery.png'],
        $image->code   => 'product/1/main.png',
    ]]);

    expect(displayImageUrl($product))->toBe(Storage::url('product/1/main.png'));
});

it('shows nothing for a gallery holding only videos', function (): void {
    $gallery = displayImageAttribute('gallery');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$gallery, 1]]]]);

    $product = displayImageProduct($family, ['common' => [$gallery->code => ['product/1/clip.mp4']]]);

    expect(displayImageUrl($product))->toBeNull();
});

it('reads the image of the channel and locale being edited', function (): void {
    $image = displayImageAttribute('image', ['value_per_channel' => 1, 'value_per_locale' => 1]);

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $product = displayImageProduct($family, ['channel_locale_specific' => [
        'default' => [
            'en_US' => [$image->code => 'product/1/en.jpg'],
            'fr_FR' => [$image->code => 'product/1/fr.jpg'],
        ],
    ]]);

    expect(displayImageUrl($product, 'default', 'en_US'))->toBe(Storage::url('product/1/en.jpg'))
        ->and(displayImageUrl($product, 'default', 'fr_FR'))->toBe(Storage::url('product/1/fr.jpg'))
        ->and(displayImageUrl($product, 'other', 'en_US'))->toBeNull();
});

it('lets a package add its own media type through config', function (): void {
    $source = new class implements DisplayImageSource
    {
        public function url(AttributeContract $attribute, mixed $value): ?string
        {
            return 'https://assets.test/thumb/'.(is_array($value) ? $value[0] : explode(',', $value)[0]);
        }
    };

    app()->instance($source::class, $source);

    config(['product_display_image.asset' => ['source' => $source::class, 'sort' => 30]]);

    $asset = displayImageAttribute('text');
    $asset->forceFill(['type' => 'asset'])->saveQuietly();

    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$asset, 1], [$image, 2]]]]);

    $assetOnly = displayImageProduct($family, ['common' => [$asset->code => '42,43']]);

    $both = displayImageProduct($family, ['common' => [$asset->code => '42', $image->code => 'product/1/main.jpg']]);

    expect(displayImageUrl($assetOnly))->toBe('https://assets.test/thumb/42')
        ->and(displayImageUrl($both))->toBe(Storage::url('product/1/main.jpg'));
});

it('ignores an attribute type that has no source configured', function (): void {
    config(['product_display_image.gallery' => null]);

    $gallery = displayImageAttribute('gallery');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$gallery, 1]]]]);

    $product = displayImageProduct($family, ['common' => [$gallery->code => ['product/1/gallery.png']]]);

    expect(app(ProductDisplayImage::class)->attributes($product))->toBeEmpty()
        ->and(displayImageUrl($product))->toBeNull();
});

it('shows the image a variant inherits from its parent', function (): void {
    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $parent = displayImageProduct($family, ['common' => [$image->code => 'product/1/parent.jpg']], ['type' => ProductType::Configurable->value]);

    $variant = displayImageProduct($family, ['common' => []], ['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    expect(displayImageUrl($variant))->toBe(Storage::url('product/1/parent.jpg'));
});

it('resolves the representative url() to the image inherited from a configurable ancestor', function (): void {
    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $parent = displayImageProduct($family, ['common' => [$image->code => 'product/20/parent.jpg']], ['type' => ProductType::Configurable->value]);

    $variant = displayImageProduct($family, ['common' => []], ['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    $expected = Storage::url('product/20/parent.jpg');

    expect(app(ProductDisplayImage::class)->url($variant, 'default', 'en_US'))->toBe($expected)
        ->and($variant->normalizeWithImage('default', 'en_US')['image'])->toBe($expected);
});

it('walks up through a sub-configurable to the top level ancestors own image', function (): void {
    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $parent = displayImageProduct($family, ['common' => [$image->code => 'product/21/parent.jpg']], ['type' => ProductType::Configurable->value]);

    $subModel = displayImageProduct($family, ['common' => []], ['type' => ProductType::VariantGroup->value, 'parent_id' => $parent->id]);

    $variant = displayImageProduct($family, ['common' => []], ['type' => ProductType::Simple->value, 'parent_id' => $subModel->id]);

    expect(app(ProductDisplayImage::class)->url($variant, 'default', 'en_US'))->toBe(Storage::url('product/21/parent.jpg'));
});

it('prefers a sibling variants own image over a top level ancestors generic image', function (): void {
    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $parent = displayImageProduct($family, ['common' => [$image->code => 'product/22/parent.jpg']], ['type' => ProductType::Configurable->value]);

    $subModel = displayImageProduct($family, ['common' => []], ['type' => ProductType::VariantGroup->value, 'parent_id' => $parent->id]);

    displayImageProduct($family, ['common' => [$image->code => 'product/22/sibling.jpg']], ['type' => ProductType::Simple->value, 'parent_id' => $subModel->id]);

    expect(app(ProductDisplayImage::class)->url($subModel->refresh(), 'default', 'en_US'))->toBe(Storage::url('product/22/sibling.jpg'));
});

it('never writes an inherited ancestor image back onto the products own values', function (): void {
    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $parent = displayImageProduct($family, ['common' => [$image->code => 'product/23/parent.jpg']], ['type' => ProductType::Configurable->value]);

    $variant = displayImageProduct($family, ['common' => []], ['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    app(ProductDisplayImage::class)->url($variant, 'default', 'en_US');

    expect($variant->refresh()->values['common'][$image->code] ?? null)->toBeNull();
});

it('inherits an ancestors image only for the channel and locale it is set on', function (): void {
    $image = displayImageAttribute('image', ['value_per_channel' => 1, 'value_per_locale' => 1]);

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $parent = displayImageProduct($family, ['channel_locale_specific' => [
        'default' => ['en_US' => [$image->code => 'product/24/parent-en.jpg']],
    ]], ['type' => ProductType::Configurable->value]);

    $variant = displayImageProduct($family, ['common' => []], ['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    expect(app(ProductDisplayImage::class)->url($variant, 'default', 'en_US'))->toBe(Storage::url('product/24/parent-en.jpg'))
        ->and(app(ProductDisplayImage::class)->url($variant, 'default', 'fr_FR'))->toBeNull();
});

it('takes the first variant image for a parent without its own, down to the grandchildren', function (): void {
    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $model = displayImageProduct($family, ['common' => []], ['type' => ProductType::Configurable->value]);

    $subModel = displayImageProduct($family, ['common' => []], ['type' => ProductType::VariantGroup->value, 'parent_id' => $model->id]);

    displayImageProduct($family, ['common' => [$image->code => 'product/1/leaf.jpg']], ['type' => ProductType::Simple->value, 'parent_id' => $subModel->id]);

    expect(app(ProductDisplayImage::class)->variantUrl($model->refresh(), 'default', 'en_US'))->toBe(Storage::url('product/1/leaf.jpg'));
});

it('stops walking variants when stored parent ids form a cycle', function (): void {
    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $first = displayImageProduct($family, ['common' => []], ['type' => ProductType::Configurable->value]);

    $second = displayImageProduct($family, ['common' => []], ['type' => ProductType::VariantGroup->value, 'parent_id' => $first->id]);

    $first->forceFill(['parent_id' => $second->id])->saveQuietly();

    expect(app(ProductDisplayImage::class)->variantUrl($first->refresh(), 'default', 'en_US'))->toBeNull();
});

it('reads the variants of a model without images in a few queries, not one per variant', function (): void {
    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $model = displayImageProduct($family, ['common' => []], ['type' => ProductType::Configurable->value]);

    foreach (range(1, 30) as $index) {
        $subModel = displayImageProduct($family, ['common' => []], ['type' => ProductType::VariantGroup->value, 'parent_id' => $model->id]);

        displayImageProduct($family, ['common' => []], ['type' => ProductType::Simple->value, 'parent_id' => $subModel->id]);
    }

    $service = app(ProductDisplayImage::class);

    $attributes = $service->attributes($model->refresh());

    DB::enableQueryLog();

    $url = $service->variantUrl($model, 'default', 'en_US', $attributes);

    $queries = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($url)->toBeNull()
        ->and($queries)->toBeLessThan(10);
});

it('hands a source the values of a whole chunk of variants before resolving them', function (): void {
    $source = new class implements DisplayImageSource, PreloadsDisplayImages
    {
        /** @var array<int, array<int, mixed>> */
        public array $preloaded = [];

        public int $lookups = 0;

        public function preload(AttributeContract $attribute, array $values): void
        {
            $this->preloaded[] = $values;
        }

        public function url(AttributeContract $attribute, mixed $value): ?string
        {
            $this->lookups++;

            return $value === 'asset-3' ? 'https://assets.test/thumb/3' : null;
        }
    };

    app()->instance($source::class, $source);

    config(['product_display_image.asset' => ['source' => $source::class, 'sort' => 30]]);

    $asset = displayImageAttribute('text');
    $asset->forceFill(['type' => 'asset'])->saveQuietly();

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$asset, 1]]]]);

    $model = displayImageProduct($family, ['common' => []], ['type' => ProductType::Configurable->value]);

    foreach (range(1, 3) as $index) {
        displayImageProduct($family, ['common' => [$asset->code => 'asset-'.$index]], ['type' => ProductType::Simple->value, 'parent_id' => $model->id]);
    }

    expect(app(ProductDisplayImage::class)->variantUrl($model->refresh(), 'default', 'en_US'))->toBe('https://assets.test/thumb/3')
        ->and($source->preloaded)->toBe([['asset-1', 'asset-2', 'asset-3']])
        ->and($source->lookups)->toBe(3);
});

it('gives linked and searched products the same image as the edit page header, gallery included', function (): void {
    $gallery = displayImageAttribute('gallery');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$gallery, 1]]]]);

    $parent = displayImageProduct($family, ['common' => []], ['type' => ProductType::Configurable->value]);

    $variant = displayImageProduct($family, ['common' => [$gallery->code => ['product/1/variant-gallery.png']]], ['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);

    $expected = Storage::url('product/1/variant-gallery.png');

    expect($variant->refresh()->normalizeWithImage('default', 'en_US')['image'])->toBe($expected)
        ->and($parent->refresh()->normalizeWithImage('default', 'en_US')['image'])->toBe($expected)
        ->and(app(ProductDisplayImage::class)->url($parent, 'default', 'en_US'))->toBe($expected);
});

it('returns the gallery image of every level of a two level model from the product search', function (): void {
    $this->loginAsAdmin();

    $gallery = displayImageAttribute('gallery');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$gallery, 1]]]]);

    $model = displayImageProduct($family, ['common' => []], ['type' => ProductType::Configurable->value, 'sku' => 'srch-'.Str::lower(Str::random(8))]);

    $subModel = displayImageProduct($family, ['common' => []], ['type' => ProductType::VariantGroup->value, 'parent_id' => $model->id, 'sku' => $model->sku.'-red']);

    displayImageProduct($family, ['common' => [$gallery->code => ['product/1/leaf-gallery.png']]], ['type' => ProductType::Simple->value, 'parent_id' => $subModel->id, 'sku' => $model->sku.'-red-s']);

    $records = collect($this->getJson(route('admin.catalog.products.search', ['query' => $model->sku]))->assertOk()->json('data'));

    expect($records->pluck('sku')->sort()->values()->all())->toBe([$model->sku, $model->sku.'-red', $model->sku.'-red-s'])
        ->and($records->pluck('image')->unique()->values()->all())->toBe([Storage::url('product/1/leaf-gallery.png')]);
});

it('adds no extra query for the ancestor fallback once the parent is eager loaded', function (): void {
    $image = displayImageAttribute('image');

    $family = displayImageFamily([['position' => 1, 'attributes' => [[$image, 1]]]]);

    $parent = displayImageProduct($family, ['common' => [$image->code => 'product/25/parent.jpg']], ['type' => ProductType::Configurable->value]);

    foreach (range(1, 6) as $index) {
        displayImageProduct($family, ['common' => []], ['type' => ProductType::Simple->value, 'parent_id' => $parent->id]);
    }

    [$query] = app(ProductRepository::class)->queryBuilderFromDatabase(['ids' => $parent->variants()->pluck('id')->all()]);

    $children = $query->paginate(50);

    $service = app(ProductDisplayImage::class);

    $attributes = $service->attributes($parent->refresh());

    DB::flushQueryLog();
    DB::enableQueryLog();

    foreach ($children as $child) {
        $service->variantUrl($child, 'default', 'en_US', $attributes);
    }

    $baselineQueries = count(DB::getQueryLog());

    DB::flushQueryLog();

    foreach ($children as $child) {
        expect($service->url($child, 'default', 'en_US', $attributes))->toBe(Storage::url('product/25/parent.jpg'));
    }

    $withAncestorFallbackQueries = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($withAncestorFallbackQueries)->toBe($baselineQueries);
});
