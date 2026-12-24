<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Category\Models\Category;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;

beforeEach(function () {
    $this->headers = $this->getAuthenticationHeaders();
});

it('should return the list of all simple products', function () {
    $product = Product::factory()->simple()->create();

    $this->withHeaders($this->headers)->json('GET', route('admin.api.products.index'))
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'sku',
                    'status',
                    'parent',
                    'family',
                    'type',
                    'additional',
                    'created_at',
                    'updated_at',
                    'values',
                ],
            ],
            'current_page',
            'last_page',
            'total',
            'links' => [
                'first',
                'last',
                'next',
                'prev',
            ],
        ])
        ->assertJsonFragment(['total' => Product::where('type', ProductType::Simple->value)->count()]);

    $response = $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.index', [
            'filters' => json_encode(['sku' => [['operator' => '=', 'value' => $product->sku]]]),
        ]))
        ->assertOk()
        ->json('data');

    $product->refresh();

    $responseProduct = collect($response)->firstWhere('sku', $product->sku);

    expect($responseProduct)->not->toBeNull();
    expect($responseProduct['sku'])->toBe($product->sku);
    expect($responseProduct['status'])->toBe((bool) $product->status);
    expect($responseProduct['parent'])->toBe($product->parent?->sku);
    expect($responseProduct['family'])->toBe($product->attribute_family->code);
    expect($responseProduct['type'])->toBe($product->type);
    expect($responseProduct['additional'])->toEqual($product->additional);
    expect($responseProduct['values'])->toEqual($product->values);
});

it('should return the simple product using the code', function () {
    $product = Product::factory()->simple()->create();
    $simpleProduct = Product::where('type', ProductType::Simple->value)->first();

    $this->withHeaders($this->headers)->json('GET', route('admin.api.products.get', ['code' => $simpleProduct->sku]))
        ->assertOK()
        ->assertJsonStructure([
            'sku',
            'status',
            'parent',
            'family',
            'type',
            'created_at',
            'updated_at',
            'values',
        ])
        ->assertJsonFragment(['sku' => $simpleProduct->sku]);
});

it('filters products by status using supported boolean representations', function (mixed $value, bool $expectedStatus) {
    $enabled = Product::factory()->simple()->create(['status' => 1]);
    $disabled = Product::factory()->simple()->create(['status' => 0]);
    $matchingProductsCount = Product::query()
        ->where('type', ProductType::Simple->value)
        ->where('status', $expectedStatus)
        ->count();

    $response = $this->withHeaders($this->headers)->json('GET', route('admin.api.products.index', [
        'filters' => json_encode(['status' => [['operator' => '=', 'value' => $value]]]),
        'page'    => (int) ceil($matchingProductsCount / 100),
        'limit'   => 100,
    ]))->assertOk();

    $skus = array_column($response->json('data'), 'sku');

    expect($skus)->toContain($expectedStatus ? $enabled->sku : $disabled->sku)
        ->not->toContain($expectedStatus ? $disabled->sku : $enabled->sku);
})->with([
    'JSON true'        => [true, true],
    'JSON false'       => [false, false],
    'numeric one'      => [1, true],
    'numeric zero'     => [0, false],
    'encoded string 1' => ['1', true],
    'encoded string 0' => ['0', false],
]);

it('rejects malformed product status values with 422', function (mixed $value) {
    $this->withHeaders($this->headers)->json('GET', route('admin.api.products.index', [
        'filters' => json_encode(['status' => [['operator' => '=', 'value' => $value]]]),
    ]))->assertUnprocessable();
})->with([
    'arbitrary string' => ['enabled'],
    'nested list'      => [[1]],
]);

it('filters every SKU in a list regardless of its order', function (string $route, ProductType $type, string $operator): void {
    [$first, $second, $third] = Product::factory()->count(3)->create(['type' => $type->value]);
    $skus = [$first->sku, $second->sku];
    $expected = $operator === 'IN' ? $skus : [$third->sku];

    foreach ([$skus, array_reverse($skus)] as $list) {
        $response = $this->withHeaders($this->headers)->getJson(route($route, [
            'search_after' => $first->id - 1,
            'filters'      => json_encode(['sku' => [['operator' => $operator, 'value' => $list]]]),
        ]))->assertOk();

        expect(array_column($response->json('data'), 'sku'))->toEqualCanonicalizing($expected);
    }
})->with([
    'simple'       => ['admin.api.products.index', ProductType::Simple],
    'configurable' => ['admin.api.configrable_products.index', ProductType::Configurable],
])->with(['IN', 'NOT IN']);

it('rejects nested members in product SKU list filters with 422', function (mixed $member) {
    $this->withHeaders($this->headers)->json('GET', route('admin.api.products.index', [
        'filters' => json_encode(['sku' => [['operator' => 'IN', 'value' => ['SKU-1', $member]]]]),
    ]))->assertUnprocessable();
})->with([
    'nested array member'  => [['SKU-2']],
    'nested object member' => [(object) ['sku' => 'SKU-2']],
]);

it('should give warning if simple product sku does not exists', function () {
    $this->withHeaders($this->headers)->json('GET', route('admin.api.products.get', ['code' => 'abcxyz']))
        ->assertStatus(404)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => false]);
});

it('should create the product', function (array $parentField): void {
    $family = AttributeFamily::first();
    $sku = fake()->word();

    $product = [
        'sku'    => $sku,
        ...$parentField,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku' => $sku,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.products.store'), $product)
        ->assertStatus(201)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $this->assertDatabaseHas($this->getFullTableName(Product::class), ['sku' => $product['sku'], 'parent_id' => null]);
})->with([
    'parent sent as null' => [['parent' => null]],
    'parent key omitted'  => [[]],
]);

it('should give validation message when sku is not unique during create the product', function () {
    $product = Product::factory()->simple()->create([
        'sku'    => 'new_unique_sku',
        'values' => [
            'common' => ['sku' => 'new_unique_sku'],
        ],
    ]);

    $family = AttributeFamily::first();

    $product = [
        'sku'    => 'new_unique_sku',
        'parent' => null,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku' => 'new_unique_sku',
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.products.store'), $product)
        ->assertStatus(422)
        ->assertJsonStructure([
            'success',
            'message',
            'errors',
        ])
        ->assertJsonFragment(['success' => false]);

    $this->assertDatabaseHas($this->getFullTableName(Product::class), ['sku' => $product['sku']]);
});

it('should give validation message if family does not exists during create the product', function () {
    $sku = fake()->word();

    $product = [
        'sku'    => $sku,
        'parent' => null,
        'family' => fake()->word(),
        'values' => [
            'common' => [
                'sku' => $sku,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.products.store'), $product)
        ->assertStatus(404)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => false]);
});

it('rejects product creation values for attributes outside the requested family', function (): void {
    $family = AttributeFamily::firstOrFail();
    $attribute = Attribute::factory()->create([
        'code'              => 'api_outside_family',
        'type'              => 'text',
        'value_per_locale'  => false,
        'value_per_channel' => false,
    ]);
    $sku = 'api-family-check-'.fake()->unique()->numerify('#####');

    $response = $this->withHeaders($this->headers)->json('POST', route('admin.api.products.store'), [
        'family' => $family->code,
        'type'   => 'simple',
        'values' => [
            'common' => [
                'sku'                  => $sku,
                $attribute->code       => 'value outside family',
            ],
        ],
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['common.'.$attribute->code]);

    $this->assertDatabaseMissing($this->getFullTableName(Product::class), ['sku' => $sku]);
});

it('rejects product update values for attributes outside the product family', function (): void {
    $product = Product::factory()->simple()->create();
    $attribute = Attribute::factory()->create([
        'code'              => 'api_update_outside_family',
        'type'              => 'text',
        'value_per_locale'  => false,
        'value_per_channel' => false,
    ]);

    $response = $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $product->sku]), [
        'family' => $product->attribute_family->code,
        'values' => [
            'common' => [
                'sku'                  => $product->sku,
                $attribute->code       => 'value outside family',
            ],
        ],
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['common.'.$attribute->code]);

    $this->assertArrayNotHasKey($attribute->code, $product->fresh()->values['common'] ?? []);
});

it('should give validation message for all the required fields during create the product', function () {
    $product = [];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.products.store'), $product)
        ->assertStatus(422)
        ->assertJsonStructure([
            'success',
            'message',
            'errors' => [
                'values',
                'family',
                'values.common.sku',
            ],
        ])
        ->assertJsonFragment(['success' => false]);
});

it('should update the product', function () {
    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);
    $attribute = Attribute::factory()->create(['value_per_locale' => false, 'value_per_channel' => false, 'type' => 'text']);
    $family->first()->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);
    $category = Category::whereNotNull('parent_id')->first() ?? Category::factory()->create(['parent_id' => Category::first()->id]);

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'            => $product->sku,
                $attribute->code => 'text update',
            ],
            'categories' => [
                $category->code,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertEquals('text update', $product->values['common'][$attribute->code] ?? '');
    $this->assertEquals([$category->code], $product->values['categories'] ?? '');
});

it('fires catalog.product.update.after when a simple product is updated via REST', function () {
    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id)->first();
    $attribute = Attribute::factory()->create(['value_per_locale' => false, 'value_per_channel' => false, 'type' => 'text']);
    $family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    Event::fake(['catalog.product.update.after']);

    $payload = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku'            => $product->sku,
                $attribute->code => 'webhook-trigger-value',
            ],
        ],
    ];

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.products.update', ['code' => $product->sku]), $payload)
        ->assertOk();

    Event::assertDispatchedTimes('catalog.product.update.after', 1);
});

it('should delete the product', function () {
    $product = Product::factory()->simple()->create();
    $response = $this->withHeaders($this->headers)
        ->json('DELETE', route('admin.api.products.delete', ['code' => $product->sku]));
    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);
    $this->assertDatabaseMissing($this->getFullTableName(Product::class), [
        'sku' => $product->sku,
    ]);
});

it('should return 404 if product not found for delete', function () {
    $nonExistingSku = 'non-existing-sku';
    $response = $this->withHeaders($this->headers)
        ->json('DELETE', route('admin.api.products.delete', ['code' => 'non-existing-sku']));

    $response->assertStatus(404)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => false])
        ->assertJsonFragment(['message' => trans('admin::app.catalog.products.product-not-found', ['sku' => (string) $nonExistingSku])]);
});

it('should patch the product successfully', function () {
    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::find($product->attribute_family_id);

    $attribute = Attribute::factory()->create(['value_per_locale' => false, 'value_per_channel' => false, 'type' => 'text']);

    $family->first()->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
        ],
    ];
    $response = $this->withHeaders($this->headers)
        ->json('PATCH', route('admin.api.products.patch', ['sku' => $product->sku]), $updatedproduct);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true, 'message' => trans('admin::app.catalog.products.update-success')]);

    $product->refresh();

    $this->assertDatabaseHas($this->getFullTableName(Product::class), [
        'sku'                 => $product->sku,
        'attribute_family_id' => $family->first()->id,
    ]);
});

it('should partially update the product associations', function () {
    $product = Product::factory()->simple()->create();
    $family = AttributeFamily::where('id', $product->attribute_family_id)->first();
    $attribute = Attribute::factory()->create(['value_per_locale' => false, 'value_per_channel' => false, 'type' => 'text']);
    $family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);
    $products = Product::factory()->simple()->createMany(2);
    $value = [$products->last()->sku];

    $updatedProductData = [
        'parent' => null,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'associations' => [
                'related_products' => $value,
                'up_sells'         => $value,
            ],
        ],
    ];

    $response = $this->withHeaders($this->headers)
        ->json('PATCH', route('admin.api.products.patch', ['sku' => $product->sku]), $updatedProductData);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertArrayHasKey('associations', $product->values);

    foreach (['related_products', 'up_sells'] as $type) {
        $this->assertEquals($value, $product->values['associations'][$type] ?? []);
    }
});

it('should partially update the locale specific attribute in product', function () {
    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id)->first();
    $attribute = Attribute::factory()->create(['value_per_locale' => true, 'value_per_channel' => false, 'type' => 'text']);
    $family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $channelLocales = core()->getDefaultChannel()->locales->pluck('code')->toArray();
    $locales = array_slice($channelLocales, 0, 2);

    $data = [];
    foreach ($locales as $locale) {
        $data[$locale] = [$attribute->code => 'Test '.$locale];
    }

    $updatedProductData = [
        'parent' => null,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'locale_specific' => $data,
        ],
    ];

    $response = $this->withHeaders($this->headers)
        ->json('PATCH', route('admin.api.products.patch', ['sku' => $product->sku]), $updatedProductData);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertEquals($data, $product->values['locale_specific'] ?? []);
});

it('should update the product associations', function () {
    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);
    $attribute = Attribute::factory()->create(['value_per_locale' => false, 'value_per_channel' => false, 'type' => 'text']);
    $family->first()->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $products = Product::factory()->simple()->createMany(2);

    $value = [$products->last()->sku];

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'associations' => [
                'related_products' => $value,
                'cross_sells'      => $value,
                'up_sells'         => $value,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertArrayHasKey('associations', $product->values);

    foreach (['related_products', 'cross_sells', 'up_sells'] as $type) {
        $this->assertEquals($value, $product->values['associations'][$type] ?? '');
    }
});

it('should update the locale specific attribute in product', function () {
    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);
    $attribute = Attribute::factory()->create(['value_per_locale' => true, 'value_per_channel' => false, 'type' => 'text']);
    $family->first()->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $channelLocales = core()->getDefaultChannel()->locales->pluck('code')->toArray();
    $locales = array_slice($channelLocales, 0, 2);

    $data = [];
    foreach ($locales as $locale) {
        $data[$locale] = [$attribute->code => 'Test '.$locale];
    }

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'locale_specific' => $data,
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertEquals($data, $product->values['locale_specific'] ?? '');
});

it('should update the channel specific attribute in product', function () {
    $newChannel = Channel::factory()->create();

    $newChannelCode = $newChannel->code;

    $defaultChannel = core()->getDefaultChannel();

    $attribute = Attribute::factory()->create(['value_per_channel' => true, 'type' => 'text']);

    $attributeCode = $attribute->code;

    $product = Product::Factory()->simple()->create([
        'values' => [
            'channel_specific' => [
                'default' => [
                    $attributeCode => 'Default Channel Value',
                ],
            ],
        ],
    ]);

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'channel_specific' => [
                $newChannelCode => [
                    $attributeCode => 'New Channel Value',
                ],
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();
    $product = Product::where('sku', $product->sku)->first();

    $this->assertArrayHasKey('channel_specific', $product->values);

    $this->assertEquals('New Channel Value', $product->values['channel_specific'][$newChannelCode][$attributeCode] ?? '');

    $this->assertEquals($updatedproduct['values']['channel_specific'], $product->values['channel_specific'] ?? '');
});

it('should store the channel and locale wise attribute value in product correctly', function () {
    Locale::whereIn('code', ['fr_FR', 'es_ES', 'de_DE'])->update(['status' => 1]);

    $newChannel = Channel::factory()->create();

    $newChannelLocale = $newChannel->locales->first()->code;

    $newChannelCode = $newChannel->code;

    $defaultChannel = core()->getDefaultChannel();

    $defaultChannelLocale = $defaultChannel->locales->first()->code;

    $attribute = Attribute::factory()->create(['value_per_locale' => true, 'value_per_channel' => true, 'type' => 'text']);

    $attributeCode = $attribute->code;

    $product = Product::Factory()->simple()->create([
        'values' => [
            'channel_locale_specific' => [
                'default' => [
                    $defaultChannelLocale => [
                        $attributeCode => 'Default Channel Value',
                    ],
                ],
            ],
        ],
    ]);

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'channel_locale_specific' => [
                $newChannelCode => [
                    $newChannelLocale => [
                        $attributeCode => 'New Channel Locale Value',
                    ],
                ],
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertArrayHasKey('channel_locale_specific', $product->values);

    $this->assertEquals('New Channel Locale Value', $product->values['channel_locale_specific'][$newChannelCode][$newChannelLocale][$attributeCode] ?? '');

    $this->assertEquals($updatedproduct['values']['channel_locale_specific'], $product->values['channel_locale_specific'] ?? '');
});

it('should return validation error for unique common attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['is_unique' => 1, 'type' => 'text']);

    $attributeCode = $attribute->code;

    $value = 'Already Present Value';

    Product::factory()->create(['values' => ['common' => [$attributeCode => $value]]]);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => $value,
            ],
        ],
    ];

    config(['elasticsearch.enabled' => false]);

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(422)
        ->assertJsonStructure([
            'success',
            'message',
            'errors' => [
                'common.'.$attributeCode,
            ],
        ])
        ->assertJsonFragment(['success' => false]);

    config(['elasticsearch.enabled' => true]);

    $product->refresh();

    $this->assertNotEquals($value, $product->values['common'][$attributeCode] ?? '');
});

it('should return validation error for unique channel and locale wise attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['is_unique' => true, 'value_per_channel' => true, 'value_per_locale' => true, 'type' => 'text']);

    $attributeCode = $attribute->code;

    $localeCode = core()->getDefaultChannel()->locales()->first()->code;

    $value = 'Already Present Value';

    Product::factory()->create([
        'values' => [
            'channel_locale_specific' => [
                'default' => [
                    $localeCode => [
                        $attributeCode => $value,
                    ],
                ],
            ],
        ],
    ]);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'channel_locale_specific' => [
                'default' => [
                    $localeCode => [
                        $attributeCode => $value,
                    ],
                ],
            ],
        ],
    ];

    config(['elasticsearch.enabled' => false]);

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(422)
        ->assertJsonStructure([
            'success',
            'message',
            'errors' => [
                'channel_locale_specific.default.'.$localeCode.'.'.$attributeCode,
            ],
        ])
        ->assertJsonFragment(['success' => false]);

    config(['elasticsearch.enabled' => true]);

    $product->refresh();

    $this->assertNotEquals($value, $product->values['channel_locale_specific']['default'][$localeCode][$attributeCode] ?? '');
});

it('should return validation error for unique channel wise attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['is_unique' => true, 'value_per_channel' => true, 'type' => 'text']);

    $attributeCode = $attribute->code;

    $value = 'Already Present Value';

    Product::factory()->create([
        'values' => [
            'channel_specific' => [
                'default' => [
                    $attributeCode => $value,
                ],
            ],
        ],
    ]);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'channel_specific' => [
                'default' => [
                    $attributeCode => $value,
                ],
            ],
        ],
    ];

    config(['elasticsearch.enabled' => false]);

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(422)
        ->assertJsonStructure([
            'success',
            'message',
            'errors' => [
                'channel_specific.default.'.$attributeCode,
            ],
        ])
        ->assertJsonFragment(['success' => false]);

    config(['elasticsearch.enabled' => true]);

    $product->refresh();

    $this->assertNotEquals($value, $product->values['channel_specific']['default'][$attributeCode] ?? '');
});

it('should return validation error for unique locale wise attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['is_unique' => true, 'value_per_locale' => true, 'type' => 'text']);

    $attributeCode = $attribute->code;

    $localeCode = core()->getDefaultChannel()->locales->first()->code;

    $value = 'Already Present Value';

    Product::factory()->create([
        'values' => [
            'locale_specific' => [
                $localeCode => [
                    $attributeCode => $value,
                ],
            ],
        ],
    ]);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'locale_specific' => [
                $localeCode => [
                    $attributeCode => $value,
                ],
            ],
        ],
    ];

    config(['elasticsearch.enabled' => false]);

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(422)
        ->assertJsonStructure([
            'success',
            'message',
            'errors' => [
                'locale_specific.'.$localeCode.'.'.$attributeCode,
            ],
        ])
        ->assertJsonFragment(['success' => false]);

    config(['elasticsearch.enabled' => true]);

    $product->refresh();

    $this->assertNotEquals($value, $product->values['locale_specific'][$localeCode][$attributeCode] ?? '');
});

/** Update cases for the simple product different attribute type values */
it('should store the price attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['type' => 'price']);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $attributeCode = $attribute->code;

    $value = [];

    foreach (core()->getDefaultChannel()->currencies as $currency) {
        $value[$currency->code] = (string) random_int(1, 1000);
    }

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => $value,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertEquals($value, $product->values['common'][$attributeCode] ?? '');
});

it('should store the boolean attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['type' => 'boolean']);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $attributeCode = $attribute->code;

    $value = 'true';

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => $value,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertEquals($value, $product->values['common'][$attributeCode] ?? '');
});

it('should store the select attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['type' => 'select']);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $attributeCode = $attribute->code;

    $value = $attribute->options->first()->code;

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => $value,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertEquals($value, $product->values['common'][$attributeCode] ?? '');
});

it('should store the multi select attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['type' => 'multiselect']);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $attributeCode = $attribute->code;

    $value = implode(',', $attribute->options->pluck('code')->toArray());

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => $value,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertEquals($value, $product->values['common'][$attributeCode] ?? '');
});

it('should store the date time attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['type' => 'datetime']);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $attributeCode = $attribute->code;

    $value = '2024-09-04 12:00:00';

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => $value,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertEquals($value, $product->values['common'][$attributeCode] ?? '');
});

it('should store the checkbox attribute value when updating simple product', function () {
    $attribute = Attribute::factory()->create(['type' => 'checkbox']);

    $product = Product::factory()->simple()->create();

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $attributeCode = $attribute->code;

    $value = $attribute->options->pluck('code')->toArray();

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => implode(',', $value),
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertEquals(implode(',', $value), $product->values['common'][$attributeCode] ?? '');
});

it('should store the image attribute value when updating simple product', function () {
    $product = Product::factory()->simple()->create();
    $attribute = Attribute::factory()->create(['type' => 'image']);
    Storage::fake();

    $updatedCategory = [
        'sku'       => $product->sku,
        'file'      => UploadedFile::fake()->image('product.jpg'),
        'attribute' => $attribute->code,
    ];

    $response = $this->withHeaders($this->headers)->json('POST', route('admin.api.media-files.product.store'), $updatedCategory);
    $response->assertStatus(200);

    if (! $response->status() === 200) {
        test()->skip('Media is not exported.');
    }

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $attributeCode = $attribute->code;

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => $response->json()['data']['filePath'],
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertNotEmpty($product->values['common'][$attributeCode] ?? '');

    $this->assertTrue(Storage::exists($product->values['common'][$attributeCode]));
});

it('should store the gallery attribute value when updating simple product', function () {
    $product = Product::factory()->simple()->create();
    $attribute = Attribute::factory()->create(['type' => 'gallery']);
    Storage::fake();

    $updatedProduct = [
        'sku'  => $product->sku,
        'file' => [
            UploadedFile::fake()->image('product.jpg'),
            UploadedFile::fake()->image('product2.jpg'),
            UploadedFile::fake()->image('product3.jpg'),
        ],
        'attribute' => $attribute->code,
    ];

    $response = $this->withHeaders($this->headers)->json('POST', route('admin.api.media-files.product.store'), $updatedProduct);
    $response->assertStatus(200);

    if (! $response->status() === 200) {
        test()->skip('Media is not exported.');
    }

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $attributeCode = $attribute->code;

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => explode(',', $response->json()['data']['filePath']),
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertNotEmpty($product->values['common'][$attributeCode] ?? '');

    foreach ($product->values['common'][$attributeCode] as $media) {
        $this->assertTrue(Storage::exists($media));
    }
});

it('should store the file attribute value when updating simple product', function () {
    $product = Product::factory()->simple()->create();
    $attribute = Attribute::factory()->create(['type' => 'file']);
    Storage::fake();

    $updatedCategory = [
        'sku'       => $product->sku,
        'file'      => UploadedFile::fake()->create('product.pdf', 100),
        'attribute' => $attribute->code,
    ];

    $response = $this->withHeaders($this->headers)->json('POST', route('admin.api.media-files.product.store'), $updatedCategory);
    $response->assertStatus(200);

    if (! $response->status() === 200) {
        test()->skip('Media is not exported.');
    }

    $family = AttributeFamily::where('id', $product->attribute_family_id);

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $attributeCode = $attribute->code;

    $updatedproduct = [
        'sku'    => $product->sku,
        'parent' => null,
        'family' => $family->first()->code,
        'values' => [
            'common' => [
                'sku'          => $product->sku,
                $attributeCode => $response->json()['data']['filePath'],
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $updatedproduct['sku']]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $product->refresh();

    $this->assertNotEmpty($product->values['common'][$attributeCode] ?? '');

    $this->assertTrue(Storage::exists($product->values['common'][$attributeCode]));
});

/**
 * Product Status Tests
 */
it('should save the product status while creating the product', function () {
    $family = AttributeFamily::first();
    $sku = fake()->word();

    $product = [
        'sku'    => $sku,
        'status' => true,
        'parent' => null,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku' => $sku,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.products.store'), $product)
        ->assertStatus(201)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $this->assertDatabaseHas($this->getFullTableName(Product::class), ['sku' => $product['sku'], 'status' => 1]);
});

it('should update the product status', function () {
    $product = Product::factory()->simple()->create();

    $sku = $product->sku;

    $updatedproduct = [
        'sku'    => $sku,
        'status' => (bool) (! $product->status),
        'family' => $product->attribute_family->code,
        'parent' => null,
        'values' => [
            'common' => [
                'sku' => $sku,
            ],
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.products.update', ['code' => $sku]), $updatedproduct)
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'message',
        ])
        ->assertJsonFragment(['success' => true]);

    $this->assertDatabaseHas($this->getFullTableName(Product::class), [
        'sku'    => $updatedproduct['sku'],
        'status' => (int) $updatedproduct['status']],
    );
});

it('should sanitize textarea fields when creating a product', function () {
    $family = AttributeFamily::first();
    $sku = fake()->word();

    $product = [
        'sku'    => $sku,
        'status' => true,
        'parent' => null,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku' => $sku,
            ],
            'channel_locale_specific' => [
                'default' => [
                    'en_US' => [
                        'name'  => 'Simple Product 5',
                        'price' => [
                            'USD' => '100',
                        ],
                        'description' => "<h2>Premium Leather Backpack</h2>\r\n<p>This <strong>high-quality leather backpack</strong> is perfect for daily use or travel. Made from genuine leather with <em>water-resistant</em> treatment.</p>\r\n<p>&nbsp;</p>\r\n<p>Click me <img src=\"https://devdocs.unopim.com/logo.png\" alt=\"logo.png\"></p>\r\n<p>&nbsp;</p>\r\n<h3>Key Features:</h3>\r\n<ul>\r\n<li>Genuine full-grain leather</li>\r\n<li>Padded laptop compartment (fits up to 15\")</li>\r\n<li>Water-resistant exterior</li>\r\n<li>Adjustable shoulder straps</li>\r\n</ul>\r\n<p>&nbsp;</p>\r\n<p>Available in multiple colors:</p>\r\n<table>\r\n<thead>\r\n<tr>\r\n<th>Color</th>\r\n<th>SKU</th>\r\n<th>Price</th>\r\n</tr>\r\n</thead>\r\n<tbody>\r\n<tr>\r\n<td>Brown</td>\r\n<td>LB-BR-001</td>\r\n<td>$129.99</td>\r\n</tr>\r\n<tr>\r\n<td>Black</td>\r\n<td>LB-BL-001</td>\r\n<td>$129.99</td>\r\n</tr>\r\n</tbody>\r\n</table>\r\n<p><a>Click here</a></p>\r\n<h4>Care Instructions</h4>\r\n<p>Clean with a damp cloth and leather conditioner. <a>View detailed care guide</a>.</p>\r\n<p><img src=\"https://devdocs.unopim.com/logo.png\" alt=\"Backpack Front View\" width=\"400\" height=\"300\"></p>\r\n<p><img src=\"https://devdocs.unopim.com/logo.png\" alt=\"Backpack Interior\" width=\"400\" height=\"300\"></p>",
                    ],
                ],
            ],
        ],
    ];

    $response = $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), $product);

    $response->assertStatus(201);

    $createdProduct = Product::where('sku', $product['sku'])->first();

    $productValues = $createdProduct->values;

    $description = $productValues['channel_locale_specific']['default']['en_US']['description'] ?? '';

    $this->assertStringNotContainsString('<script>', $description);
    $this->assertStringNotContainsString('alert(\'malicious code\')', $description);
    $this->assertStringNotContainsString('<iframe', $description);
    $this->assertStringNotContainsString('javascript:', $description);

    $this->assertStringContainsString('<h2>Premium Leather Backpack</h2>', $description);
    $this->assertStringContainsString('<strong>high-quality leather backpack</strong>', $description);
    $this->assertStringContainsString('<table>', $description);
    $this->assertStringContainsString('<img src="https://devdocs.unopim.com/logo.png"', $description);
});

it('should sanitize textarea fields when updating a product', function () {
    $product = Product::factory()->simple()->create();

    $updatedProduct = [
        'sku'    => $product->sku,
        'status' => true,
        'parent' => null,
        'family' => $product->attribute_family->code,
        'values' => [
            'common' => [
                'sku' => $product->sku,
            ],
            'channel_locale_specific' => [
                'default' => [
                    'en_US' => [
                        'description' => "<h2>Updated Product Description</h2>\r\n<p>This is an <strong>updated description</strong> with some formatting.</p>\r\n<script>alert('malicious code')</script>\r\n<iframe src=\"javascript:alert('xss')\"></iframe>\r\n<p><img src=\"https://devdocs.unopim.com/logo.png\" alt=\"logo.png\"></p>",
                    ],
                ],
            ],
        ],
    ];

    $response = $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.products.update', ['code' => $product->sku]), $updatedProduct);

    $response->assertStatus(200);

    $updatedProductModel = Product::where('sku', $product->sku)->first();
    $productValues = $updatedProductModel->values;
    $description = $productValues['channel_locale_specific']['default']['en_US']['description'] ?? '';

    $this->assertStringNotContainsString('<script>', $description);
    $this->assertStringNotContainsString('alert(\'malicious code\')', $description);
    $this->assertStringNotContainsString('<iframe', $description);
    $this->assertStringNotContainsString('javascript:', $description);

    $this->assertStringContainsString('<h2>Updated Product Description</h2>', $description);
    $this->assertStringContainsString('<strong>updated description</strong>', $description);
    $this->assertStringContainsString('<img src="https://devdocs.unopim.com/logo.png"', $description);
});

it('should patch sanitize textarea fields when updating a product', function () {
    $family = AttributeFamily::first();
    $sku = fake()->word();

    $product = [
        'sku'    => $sku,
        'status' => true,
        'parent' => null,
        'family' => $family->code,
        'values' => [
            'common' => [
                'sku' => $sku,
            ],
            'channel_locale_specific' => [
                'default' => [
                    'en_US' => [
                        'name'  => 'Simple Product 5',
                        'price' => [
                            'USD' => '100',
                        ],
                        'description' => '<h2>Premium Leather Backpack</h2>',
                    ],
                ],
            ],
        ],
    ];

    $updatedProduct = [
        'values' => [
            'channel_locale_specific' => [
                'default' => [
                    'en_US' => [
                        'description' => "<h2>Updated Product Description</h2>\r\n<p>This is an <strong>updated description</strong> with some formatting.</p>\r\n<script>alert('malicious code')</script>\r\n<iframe src=\"javascript:alert('xss')\"></iframe>\r\n<p><img src=\"https://devdocs.unopim.com/logo.png\" alt=\"logo.png\"></p>",
                    ],
                ],
            ],
        ],
    ];

    $responsePost = $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), $product);

    $responsePost->assertStatus(201);

    $response = $this->withHeaders($this->headers)
        ->json('PATCH', route('admin.api.products.patch', ['sku' => $product['sku']]), $updatedProduct);

    $response->assertStatus(200);

    $updatedProductModel = Product::where('sku', $product['sku'])->first();
    $productValues = $updatedProductModel->values;
    $description = $productValues['channel_locale_specific']['default']['en_US']['description'] ?? '';

    $this->assertStringNotContainsString('<script>', $description);
    $this->assertStringNotContainsString('alert(\'malicious code\')', $description);
    $this->assertStringNotContainsString('<iframe', $description);
    $this->assertStringNotContainsString('javascript:', $description);

    $this->assertStringContainsString('<h2>Updated Product Description</h2>', $description);
    $this->assertStringContainsString('<strong>updated description</strong>', $description);
    $this->assertStringContainsString('<img src="https://devdocs.unopim.com/logo.png"', $description);
});

it('rejects a malformed scoped value at its exact path', function (string $path): void {
    $values = ['common' => ['sku' => 'invalid-scope']];
    data_set($values, $path, 'invalid');

    $this->withHeaders($this->headers)->postJson(route('admin.api.products.store'), [
        'family' => AttributeFamily::firstOrFail()->code,
        'values' => $values,
    ])->assertUnprocessable()->assertJsonValidationErrors($path);

    $this->assertDatabaseMissing('products', ['sku' => 'invalid-scope']);
})->with([
    'locale_specific', 'locale_specific.en_US',
    'channel_specific', 'channel_specific.default',
    'channel_locale_specific', 'channel_locale_specific.default', 'channel_locale_specific.default.en_US',
]);
