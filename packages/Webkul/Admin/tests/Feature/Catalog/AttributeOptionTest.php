<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\Attribute\Models\AttributeOptionTranslation;
use Webkul\Product\Models\Product;

beforeEach(function () {
    $this->loginAsAdmin();
});

it('should return the attribute options for an attribute', function () {
    $attribute = Attribute::factory()->create(['type' => 'multiselect']);

    $response = $this->getJson(route('admin.catalog.attributes.options.index', $attribute->id))
        ->assertStatus(200);

    $json = $response->json();

    $this->assertIsArray($json);
    $this->assertArrayHasKey('records', $json);
    $this->assertIsArray($json['records']);

    $optionCount = AttributeOption::where('attribute_id', $attribute->id)->count();

    // Default 3 options are created in AttributeFactory for select, multiselect, and checkbox types
    $this->assertCount(3, $json['records']);
});

it('should not allow duplicate option code for the same attribute', function () {
    $attribute = Attribute::factory()->create(['type' => 'select']);
    $attributeId = $attribute->id;
    $option = $attribute->options()->first();

    $payload = [
        'code'    => $option->code,
        'locales' => [
            'en_US' => [
                'label' => 'Duplicate Option Label',
            ],
        ],
    ];

    $this->postJson(route('admin.catalog.attributes.options.store', $attributeId), $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('code');

    $exists = DB::table($this->getFullTableName(AttributeOption::class))
        ->where('code', $option->code)
        ->where('attribute_id', $attributeId)
        ->where('id', '!=', $option->id)
        ->exists();

    expect($exists)->toBeFalse();
});

it('should create the attribute option', function () {
    $attribute = Attribute::factory()->create(['type' => 'select']);
    $attributeId = $attribute->id;

    $payload = [
        'code'    => 'test_option',
        'locales' => [
            'en_US' => [
                'label' => 'Test Option Label',
            ],
        ],
    ];

    $response = $this->postJson(route('admin.catalog.attributes.options.store', $attributeId), $payload)
        ->assertStatus(200)
        ->assertJsonFragment(['message' => trans('admin::app.catalog.attributes.edit.option.create-success')]);

    $this->assertDatabaseHas($this->getFullTableName(AttributeOption::class), ['code' => 'test_option', 'attribute_id' => $attributeId]);

    $optionId = AttributeOption::where('code', 'test_option')->where('attribute_id', $attributeId)->first()->id;

    $this->assertDatabaseHas(
        $this->getFullTableName(AttributeOptionTranslation::class),
        ['label' => 'Test Option Label', 'locale' => 'en_US', 'attribute_option_id' => $optionId]
    );
});

it('should update the attribute option', function () {
    $attribute = Attribute::factory()->create(['type' => 'select']);
    $option = $attribute->options()->first();

    $payload = [
        'code'    => 'updated_option',
        'locales' => [
            'en_US' => [
                'label' => 'Updated Option Label',
            ],
        ],
    ];

    $response = $this->putJson(route('admin.catalog.attributes.options.update', [$attribute->id, $option->id]), $payload);
    $response->assertStatus(200)
        ->assertJsonFragment(['message' => trans('admin::app.catalog.attributes.edit.option.update-success')]);

    $this->assertDatabaseHas($this->getFullTableName(AttributeOptionTranslation::class), ['attribute_option_id' => $option->id, 'label' => 'Updated Option Label', 'locale' => 'en_US']);
});

it('should delete the attribute option', function () {
    $attribute = Attribute::factory()->create(['type' => 'select']);
    $option = $attribute->options()->first();

    $response = $this->deleteJson(route('admin.catalog.attributes.options.delete', [$attribute->id, $option->id]));
    $response->assertStatus(200)
        ->assertJsonFragment(['message' => trans('admin::app.catalog.attributes.edit.option.delete-success')]);

    $this->assertDatabaseMissing($this->getFullTableName(AttributeOption::class), ['id' => $option->id, 'attribute_id' => $attribute->id]);
});

it('should update the sort order of attribute options when sorted up', function () {
    $attribute = Attribute::factory()->create(['type' => 'select']);

    $attributeId = $attribute->id;

    $options = $attribute->options()->orderBy('sort_order')->get();

    $optionIds = [$options[2]->id, $options[0]->id, $options[1]->id];

    $fromIndex = $options[2]->id;
    $toIndex = $options[0]->id;

    $direction = 'up';

    $payload = [
        'attributeId' => $attributeId,
        'fromIndex'   => $fromIndex,
        'toIndex'     => $toIndex,
        'optionIds'   => $optionIds,
        'direction'   => $direction,
    ];

    $this->putJson(route('admin.catalog.attributes.options.update_sort', $attributeId), $payload)
        ->assertStatus(200)
        ->assertJsonFragment(['message' => trans('admin::app.catalog.attributes.edit.option.sort-update-success')]);

    $attribute->refresh();

    $sortedOptionIds = $attribute->options()->orderBy('sort_order')->get()->map(fn ($option) => $option->id);

    $this->assertEquals($optionIds, $sortedOptionIds->toArray());
});

it('should update the sort order of attribute options when sorted down', function () {
    $attribute = Attribute::factory()->create(['type' => 'select']);

    $attributeId = $attribute->id;

    $options = $attribute->options()->orderBy('sort_order')->get();

    $optionIds = [$options[2]->id, $options[1]->id, $options[0]->id];

    $fromIndex = $options[0]->id;
    $toIndex = $options[2]->id;

    $direction = 'down';

    $payload = [
        'attributeId' => $attributeId,
        'fromIndex'   => $fromIndex,
        'toIndex'     => $toIndex,
        'optionIds'   => $optionIds,
        'direction'   => $direction,
    ];

    $this->putJson(route('admin.catalog.attributes.options.update_sort', $attributeId), $payload)
        ->assertStatus(200)
        ->assertJsonFragment(['message' => trans('admin::app.catalog.attributes.edit.option.sort-update-success')]);

    $attribute->refresh();

    $sortedOptionIds = $attribute->options()->orderBy('sort_order')->get()->map(fn ($option) => $option->id);

    $this->assertEquals($optionIds, $sortedOptionIds->toArray());
});

it('should return the attribute option for edit modal', function () {
    $attribute = Attribute::factory()->create(['type' => 'select']);
    $attributeId = $attribute->id;
    $option = $attribute->options()->first();

    $locale = app()->getLocale() ?? 'en_US';

    $translation = $option->getNewTranslation($locale);

    $translation->label = 'Option Label';
    $translation->save();

    $response = $this->getJson(route('admin.catalog.attributes.options.edit', [$attributeId, $option->id]))
        ->assertStatus(200)
        ->assertJsonStructure([
            'option' => [
                'id',
                'code',
                'attribute_id',
                'sort_order',
                'locales',
                'translations',
            ],
        ])
        ->json('option');

    $this->assertEquals($option->id, $response['id']);
    $this->assertEquals($attributeId, $response['attribute_id']);

    $this->assertEquals(
        $option->translations->where('locale', $locale)->first()?->label,
        $response['locales'][$locale]
    );
});

it('keeps assigned attribute options and product values without dispatching delete events', function (string $type, string $scope): void {
    $attribute = Attribute::factory()->create([
        'type'              => $type,
        'value_per_channel' => in_array($scope, ['channel_specific', 'channel_locale_specific'], true),
        'value_per_locale'  => in_array($scope, ['locale_specific', 'channel_locale_specific'], true),
    ]);
    [$option, $other] = $attribute->options()->orderBy('id')->get()->all();

    $value = match ($type) {
        'select'      => $scope === 'common' ? $option->id : $option->code,
        'multiselect' => $other->id.','.$option->id,
        'checkbox'    => [$other->code, $option->code],
    };

    $path = match ($scope) {
        'common'                  => "common.{$attribute->code}",
        'locale_specific'         => "locale_specific.en_US.{$attribute->code}",
        'channel_specific'        => "channel_specific.default.{$attribute->code}",
        'channel_locale_specific' => "channel_locale_specific.default.en_US.{$attribute->code}",
    };
    $values = [];
    data_set($values, $path, $value);

    $parent = $scope === 'locale_specific' ? Product::factory()->configurable()->create() : null;
    $product = Product::factory()->create(['parent_id' => $parent?->id, 'values' => $values]);
    Event::fake(['catalog.attribute.option.delete.before', 'catalog.attribute.option.delete.after']);

    $this->deleteJson(route('admin.catalog.attributes.options.delete', [$attribute->id, $option->id]))
        ->assertConflict()
        ->assertJsonPath('message', trans('admin::app.catalog.attribute-options.in-use'));

    expect($option->fresh())->not->toBeNull()
        ->and(data_get($product->fresh()->values, $path))->toBe($value);

    Event::assertNotDispatched('catalog.attribute.option.delete.before');
    Event::assertNotDispatched('catalog.attribute.option.delete.after');
})->with([
    'direct select ID'             => ['select', 'common'],
    'scoped select code'           => ['select', 'channel_specific'],
    'locale-scoped variant select' => ['select', 'locale_specific'],
    'scoped multiselect ID list'   => ['multiselect', 'channel_locale_specific'],
    'direct checkbox option list'  => ['checkbox', 'common'],
]);

it('deletes an unused option whose ID is a substring of an assigned option ID', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'multiselect']);
    $unused = $attribute->options()->first();
    $assigned = new AttributeOption([
        'attribute_id' => $attribute->id,
        'code'         => 'assigned',
        'sort_order'   => 10,
    ]);
    $assigned->id = (int) ('1'.$unused->id);
    $assigned->save();

    $product = Product::factory()->create(['values' => ['common' => [$attribute->code => (string) $assigned->id]]]);
    Event::fake(['catalog.attribute.option.delete.before', 'catalog.attribute.option.delete.after']);

    $this->deleteJson(route('admin.catalog.attributes.options.delete', [$attribute->id, $unused->id]))
        ->assertOk()
        ->assertJsonPath('message', trans('admin::app.catalog.attributes.edit.option.delete-success'));

    expect($unused->fresh())->toBeNull()
        ->and($assigned->fresh())->not->toBeNull()
        ->and($product->fresh()->values['common'][$attribute->code])->toBe((string) $assigned->id);

    Event::assertDispatched('catalog.attribute.option.delete.before');
    Event::assertDispatched('catalog.attribute.option.delete.after');
});

it('returns not found for an option belonging to a different attribute', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'select']);
    $option = Attribute::factory()->create(['type' => 'select'])->options()->first();
    Event::fake(['catalog.attribute.option.delete.before', 'catalog.attribute.option.delete.after']);

    $this->deleteJson(route('admin.catalog.attributes.options.delete', [$attribute->id, $option->id]))
        ->assertNotFound();

    expect($option->fresh())->not->toBeNull();
    Event::assertNotDispatched('catalog.attribute.option.delete.before');
    Event::assertNotDispatched('catalog.attribute.option.delete.after');
});

it('rejects a stale product write that would restore a deleted option assignment', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'select']);
    $option = $attribute->options()->first();
    $product = Product::factory()->create(['values' => ['common' => [$attribute->code => $option->code]]]);
    $staleProduct = $product->fresh();

    $product->values = ['common' => ['sku' => $product->sku]];
    $product->save();

    $this->deleteJson(route('admin.catalog.attributes.options.delete', [$attribute->id, $option->id]))
        ->assertOk();

    $staleProduct->values = ['common' => [
        'sku'            => $product->sku,
        $attribute->code => $option->code,
    ]];

    expect(fn (): bool => $staleProduct->save())->toThrow(ValidationException::class)
        ->and($product->fresh()->values['common'])->not->toHaveKey($attribute->code);
});

it('preserves a stored legacy value and rejects a newly assigned unknown option', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'multiselect']);
    $option = $attribute->options()->first();
    $product = Product::factory()->create();
    DB::table('products')->where('id', $product->id)->update([
        'values' => json_encode(['common' => [$attribute->code => 'legacy_missing']], JSON_THROW_ON_ERROR),
    ]);

    $product->refresh();
    $product->values = ['common' => [$attribute->code => 'legacy_missing,'.$option->code]];
    $product->save();

    $product->values = ['common' => [$attribute->code => 'legacy_missing,new_missing']];

    expect(fn (): bool => $product->save())->toThrow(ValidationException::class)
        ->and($product->fresh()->values['common'][$attribute->code])->toBe('legacy_missing,'.$option->code);
});
