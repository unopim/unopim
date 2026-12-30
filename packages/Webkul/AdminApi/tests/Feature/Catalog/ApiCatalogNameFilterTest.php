<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\Category\Models\Category;
use Webkul\Category\Models\CategoryField;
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

it('uses the grid operators for filterable product attributes', function (
    string $type,
    mixed $matching,
    mixed $other,
    array $condition,
): void {
    $attribute = Attribute::factory()->create(['type' => $type, 'is_filterable' => true]);

    if (in_array($type, ['select', 'multiselect'], true)) {
        $codes = array_unique([...explode(',', $matching), ...explode(',', $other), ...$condition['value']]);

        foreach ($codes as $code) {
            AttributeOption::factory()->create(['attribute_id' => $attribute->id, 'code' => $code]);
        }
    }

    $product = Product::factory()->simple()->create([
        'values' => ['common' => [$attribute->code => $matching]],
    ]);
    $otherProduct = Product::factory()->simple()->create([
        'values' => ['common' => [$attribute->code => $other]],
    ]);

    $this->withHeaders($this->getAuthenticationHeaders())->getJson(route('admin.api.products.index', [
        'filters' => json_encode([
            $attribute->code => [$condition],
            'sku'            => [['operator' => 'IN', 'value' => [$product->sku, $otherProduct->sku]]],
            'status'         => [['operator' => '=', 'value' => true]],
        ]),
    ]))->assertOk()->assertJsonFragment(['sku' => $product->sku])
        ->assertJsonMissing(['sku' => $otherProduct->sku]);
})->with([
    'text contains'       => ['text', 'Cotton Shirt', 'Silk Shirt', ['operator' => 'has', 'value' => 'Cotton']],
    'text is blank'       => ['text', '', 'Cotton Shirt', ['operator' => 'blank']],
    'boolean equals'      => ['boolean', true, false, ['operator' => 'eq', 'value' => true]],
    'select in list'      => ['select', '27', '13', ['operator' => 'in_list', 'value' => ['27', '35']]],
    'multiselect in list' => ['multiselect', '17,27', '13,14', ['operator' => 'in_list', 'value' => ['27']]],
    'date range'          => ['date', '2026-05-14', '2026-04-14', ['operator' => 'within_range', 'value' => '2026-05-01', 'value2' => '2026-05-30']],
    'price comparison'    => ['price', ['USD' => '25.00'], ['USD' => '5.00'], ['operator' => 'gt', 'value' => 10, 'currency' => 'USD']],
]);

it('rejects filters on attributes that are not filterable', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'text', 'is_filterable' => false]);

    $this->withHeaders($this->getAuthenticationHeaders())->getJson(route('admin.api.products.index', [
        'filters' => json_encode([$attribute->code => [['operator' => 'has', 'value' => 'Cotton']]]),
    ]))->assertUnprocessable();
});

it('rejects operators and operands that do not apply to the attribute', function (string $type, array $condition): void {
    $attribute = Attribute::factory()->create(['type' => $type, 'is_filterable' => true]);

    $this->withHeaders($this->getAuthenticationHeaders())->getJson(route('admin.api.products.index', [
        'filters' => json_encode([$attribute->code => [$condition]]),
    ]))->assertUnprocessable();
})->with([
    'boolean range'    => ['boolean', ['operator' => 'within_range', 'value' => true]],
    'missing end'      => ['date', ['operator' => 'within_range', 'value' => '2026-05-01']],
    'missing currency' => ['price', ['operator' => 'gt', 'value' => 10]],
]);

it('filters categories by an active custom field and parent', function (bool $localized): void {
    $field = CategoryField::factory()->create([
        'type'             => 'text',
        'status'           => 1,
        'value_per_locale' => $localized,
    ]);
    $locale = core()->getDefaultLocaleCodeFromDefaultChannel();
    $value = fake()->unique()->word();
    $parent = Category::factory()->create();
    $data = $localized
        ? ['locale_specific' => [$locale => [$field->code => $value]]]
        : ['common' => [$field->code => $value]];
    $category = Category::factory()->create([
        'parent_id'       => $parent->id,
        'additional_data' => $data,
    ]);
    Category::factory()->create(['additional_data' => $data]);
    Category::factory()->create(['parent_id' => $parent->id]);

    $this->withHeaders($this->getAuthenticationHeaders())->getJson(route('admin.api.categories.index', [
        'filters' => json_encode([
            $field->code => [['operator' => '=', 'value' => $value]],
            'parent'     => [['operator' => '=', 'value' => $parent->code]],
        ]),
    ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', $category->code);
})->with([true, false]);

it('rejects filters on inactive category fields', function (): void {
    $field = CategoryField::factory()->create(['type' => 'text', 'status' => 0]);

    $this->withHeaders($this->getAuthenticationHeaders())->getJson(route('admin.api.categories.index', [
        'filters' => json_encode([$field->code => [['operator' => '=', 'value' => 'Shoes']]]),
    ]))->assertUnprocessable();
});
