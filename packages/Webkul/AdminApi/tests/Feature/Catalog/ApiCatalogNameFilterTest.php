<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Category\Models\Category;
use Webkul\Product\Models\Product;
use Webkul\Product\Services\ProductValueMapper;

it('filters categories by their default locale name', function (): void {
    $locale = core()->getDefaultLocaleCodeFromDefaultChannel();
    $name = fake()->unique()->sentence();
    $category = Category::factory()->create([
        'additional_data' => ['locale_specific' => [$locale => ['name' => $name]]],
    ]);
    Category::factory()->create([
        'additional_data' => ['locale_specific' => [$locale => ['name' => $name.' Extra']]],
    ]);

    $this->withHeaders($this->getAuthenticationHeaders())->getJson(route('admin.api.categories.index', [
        'filters' => json_encode(['name' => [['operator' => '=', 'value' => $name]]]),
    ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', $category->code);
});

it('filters product listings by their default scope name', function (string $route, string $type): void {
    $channel = core()->getDefaultChannelCode();
    $locale = core()->getDefaultLocaleCodeFromDefaultChannel();
    $attribute = Attribute::query()->where('code', 'name')->firstOrFail();
    $mapper = app(ProductValueMapper::class);
    $name = fake()->unique()->sentence();
    $product = Product::factory()->{$type}()->create([
        'values' => $mapper->setScopedValue([], $attribute, $channel, $locale, $name),
    ]);
    Product::factory()->{$type}()->create([
        'values' => $mapper->setScopedValue([], $attribute, $channel, $locale, $name.' Extra'),
    ]);

    $this->withHeaders($this->getAuthenticationHeaders())->getJson(route($route, [
        'filters' => json_encode(['name' => [['operator' => '=', 'value' => $name]]]),
    ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', $product->sku);
})->with([
    ['admin.api.products.index', 'simple'],
    ['admin.api.configurable_products.index', 'configurable'],
]);

it('rejects non-string names', function (string $route): void {
    $this->withHeaders($this->getAuthenticationHeaders())->getJson(route($route, [
        'filters' => json_encode(['name' => [['operator' => '=', 'value' => true]]]),
    ]))->assertUnprocessable();
})->with(['admin.api.categories.index', 'admin.api.products.index']);
