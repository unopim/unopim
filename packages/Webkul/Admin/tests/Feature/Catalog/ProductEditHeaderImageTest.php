<?php

use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Repositories\ProductRepository;

it('shows the product image next to the title on the product edit page', function (): void {
    $this->loginAsAdmin();

    Attribute::firstOrCreate(['code' => 'image'], ['type' => 'image']);

    $product = Product::factory()->simple()->create();

    $product->values = ['common' => ['image' => 'product/header/front.jpg']];
    $product->save();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    expect($content)->toContain('data-product-header-image')
        ->and($content)->toContain(Storage::url('product/header/front.jpg'));
});

it('shows the placeholder next to the title when the product has no image', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->simple()->create();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    expect($content)->toContain('data-product-header-image')
        ->and($content)->toContain(unopim_asset('images/placeholder.svg'));
});

it('renders the edit page header without a leading slot unchanged', function (): void {
    $html = (string) $this->blade('<x-admin::layouts.edit-page-header title="Title" :breadcrumb="false" />');

    expect($html)->not->toContain('data-page-header-leading');
});

it('shows the sku as the page heading instead of the edit product label', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->simple()->create();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    expect($content)->not->toContain(trans('admin::app.catalog.products.edit.title').' | SKU: ')
        ->and($content)->toContain('<title>')
        ->and($content)->toContain(trans('admin::app.catalog.products.edit.title'));
});

it('stacks the header image one layer per variant level at or below the product', function (): void {
    $this->loginAsAdmin();

    $family = AttributeFamily::factory()->create();

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'header_levels_'.uniqid(),
        'levels'              => 2,
    ]);

    $model = app(ProductRepository::class)->create([
        'sku'                  => 'header-model-'.uniqid(),
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'variant_structure_id' => $structure->id,
    ]);

    $subModel = Product::factory()->create([
        'type'                => ProductType::VariantGroup->value,
        'parent_id'           => $model->id,
        'attribute_family_id' => $family->id,
    ]);

    $variant = Product::factory()->create([
        'type'                => ProductType::Simple->value,
        'parent_id'           => $subModel->id,
        'attribute_family_id' => $family->id,
    ]);

    $simple = Product::factory()->simple()->create();

    $expected = [
        [$model, 'model', 3],
        [$subModel, 'sub-model', 2],
        [$variant, 'variant', 1],
        [$simple, 'simple', 1],
    ];

    foreach ($expected as [$product, $level, $layers]) {
        $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

        expect($content)->toContain('data-product-level="'.$level.'"')
            ->and($content)->toContain('data-product-layers="'.$layers.'"')
            ->and($content)->toContain(e(trans('admin::app.catalog.products.edit.product-level.'.$level)));
    }
});

it('hands every display image candidate to the header so an upload can replace it live', function (): void {
    $this->loginAsAdmin();

    $image = Attribute::factory()->create(['code' => 'hdr_img_'.uniqid(), 'type' => 'image', 'value_per_locale' => 0, 'value_per_channel' => 0]);

    $gallery = Attribute::factory()->create(['code' => 'hdr_gal_'.uniqid(), 'type' => 'gallery', 'value_per_locale' => 0, 'value_per_channel' => 0]);

    $family = AttributeFamily::factory()->create();

    AttributeFamily::factory()->linkAttributeGroupToFamily($family);
    AttributeFamily::factory()->linkStatusAndSkuToFamily($family);
    AttributeFamily::factory()->linkAttributesToFamily($family, collect([$image, $gallery]));

    $product = Product::factory()->simple()->create(['attribute_family_id' => $family->id]);

    $product->values = ['common' => ['sku' => $product->sku, $gallery->code => ['product/header/gallery.png']]];
    $product->save();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))->assertOk()->getContent();

    preg_match("/:initial-candidates='([^']*)'/", $content, $matches);

    $candidates = json_decode(html_entity_decode($matches[1] ?? '[]'), true);

    expect(array_column($candidates, 'code'))->toBe([$image->code, $gallery->code])
        ->and($candidates[0]['url'])->toBeNull()
        ->and($candidates[1]['url'])->toBe(Storage::url('product/header/gallery.png'));
});
