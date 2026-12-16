<?php

use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Measurement\Repositories\AttributeMeasurementRepository;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Media\MediaStores;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunAnalyser;

beforeEach(function (): void {
    config(['smart_import.ai.enabled' => false]);

    $this->owner = $this->createAdminWithPermissions(permissions: ['dashboard']);

    $this->actingAs($this->owner, 'admin');

    $fields = [
        'name'              => ['text', 1, 0],
        'description'       => ['textarea', 1, 1],
        'short_description' => ['textarea', 1, 1],
        'price'             => ['price', 0, 0],
        'cost'              => ['price', 0, 0],
        'weight'            => ['text', 0, 0],
        'brand'             => ['text', 0, 0],
        'color'             => ['text', 0, 0],
        'size'              => ['text', 0, 0],
        'ean'               => ['text', 0, 0],
        'image'             => ['image', 0, 0],
        'url_key'           => ['text', 0, 0],
        'meta_title'        => ['text', 1, 0],
        'meta_keywords'     => ['text', 1, 0],
        'meta_description'  => ['text', 1, 0],
    ];

    $attributes = [];

    foreach ($fields as $code => [$type, $perLocale, $perChannel]) {
        $attributes[$code] = Attribute::factory()->make(['code' => $code, 'type' => $type, 'value_per_locale' => $perLocale, 'value_per_channel' => $perChannel]);
    }

    $catalog = Mockery::mock(Catalog::class, [
        resolve(AttributeFamilyRepository::class),
        resolve(ChannelRepository::class),
        resolve(AttributeMeasurementRepository::class),
        resolve(MediaStores::class),
    ])->makePartial();

    $catalog->shouldReceive('channels')->andReturn(['ecommerce' => ['locales' => ['en_US', 'de_DE'], 'currencies' => ['USD', 'EUR']]]);
    $catalog->shouldReceive('attributes')->andReturn($attributes);

    $this->instance(Catalog::class, $catalog);
});

it('maps a :file export without a template', function (string $file, int $headerRow, array $expected): void {
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', file_get_contents(__DIR__.'/../Fixtures/benchmark/'.$file));

    $run = SmartImportRun::query()->forceCreate(['admin_id' => $this->owner->id, 'file_name' => $file, 'file_path' => $path, 'state' => RunState::Uploaded]);

    app(RunAnalyser::class)->analyse($run);

    $run->refresh();

    expect($run->definition['source']['header_row'])->toBe($headerRow)
        ->and(array_keys($run->analysis['matches']))->toContain(...array_keys($expected))
        ->and(array_column($run->definition['targets'], 'to', 'from'))->toMatchArray($expected);
})->with([
    'shopify_products.csv' => ['shopify_products.csv', 1, [
        'Handle'           => 'group',
        'Title'            => 'name',
        'Body (HTML)'      => 'description',
        'Vendor'           => 'brand',
        'Product Category' => 'categories',
        'Variant SKU'      => 'sku',
        'Variant Price'    => 'price',
        'Variant Barcode'  => 'ean',
        'Cost per item'    => 'cost',
        'Image Src'        => 'image',
        'SEO Title'        => 'meta_title',
        'SEO Description'  => 'meta_description',
        'Color'            => 'color',
        'Size'             => 'size',
    ]],
    'woocommerce_products.csv' => ['woocommerce_products.csv', 1, [
        'SKU'               => 'sku',
        'Name'              => 'name',
        'Short description' => 'short_description',
        'Description'       => 'description',
        'Regular price'     => 'price',
        'Weight (kg)'       => 'weight',
        'Categories'        => 'categories',
        'Images'            => 'image',
        'Color'             => 'color',
        'Size'              => 'size',
    ]],
    'magento_catalog_product.csv' => ['magento_catalog_product.csv', 1, [
        'sku'               => 'sku',
        'product_type'      => 'type',
        'categories'        => 'categories',
        'name'              => 'name',
        'description'       => 'description',
        'short_description' => 'short_description',
        'weight'            => 'weight',
        'price'             => 'price',
        'url_key'           => 'url_key',
        'meta_title'        => 'meta_title',
        'meta_keywords'     => 'meta_keywords',
        'meta_description'  => 'meta_description',
        'base_image'        => 'image',
        'color'             => 'color',
    ]],
    'supplier_price_list_de.csv' => ['supplier_price_list_de.csv', 3, [
        'Artikelnummer' => 'sku',
        'Bezeichnung'   => 'name',
        'Beschreibung'  => 'description',
        'Hersteller'    => 'brand',
        'EAN'           => 'ean',
        'Einkaufspreis' => 'cost',
        'Verkaufspreis' => 'price',
        'Gewicht'       => 'weight',
        'Farbe'         => 'color',
    ]],
    'marketplace_flat_file.csv' => ['marketplace_flat_file.csv', 3, [
        'item_sku'       => 'sku',
        'item_name'      => 'name',
        'brand_name'     => 'brand',
        'standard_price' => 'price',
        'color_name'     => 'color',
        'main_image_url' => 'image',
    ]],
]);
