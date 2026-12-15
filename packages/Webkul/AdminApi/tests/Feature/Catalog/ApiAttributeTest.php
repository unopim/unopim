<?php

use Illuminate\Http\UploadedFile;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\Attribute\Models\AttributeOptionTranslation;
use Webkul\Attribute\Models\AttributeTranslation;
use Webkul\Core\Models\Locale;

beforeEach(function () {
    $this->headers = $this->getAuthenticationHeaders();
});

it('should return the list of all attributes', function () {
    $attribute = Attribute::first();

    $attributeData = [
        'code'              => $attribute->code,
        'type'              => $attribute->type,
        'swatch_type'       => $attribute->swatch_type,
        'validation'        => $attribute->validation,
        'regex_pattern'     => $attribute->regex_pattern,
        'position'          => $attribute->position,
        'is_required'       => $attribute->is_required,
        'is_unique'         => $attribute->is_unique,
        'value_per_locale'  => $attribute->value_per_locale,
        'value_per_channel' => $attribute->value_per_channel,
        'enable_wysiwyg'    => $attribute->enable_wysiwyg,
        'enable_templates'  => $attribute->enable_templates,
        'labels'            => $attribute->translations->pluck('name', 'locale')->filter()->toArray(),
    ];

    $response = $this->withHeaders($this->headers)->json('GET', route('admin.api.attributes.index'))
        ->assertOK()
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'code',
                    'type',
                    'swatch_type',
                    'validation',
                    'regex_pattern',
                    'position',
                    'is_required',
                    'is_unique',
                    'value_per_locale',
                    'value_per_channel',
                    'enable_wysiwyg',
                    'labels',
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
        ->assertJsonFragment(['total' => Attribute::count()])
        ->json('data');

    $this->assertTrue(
        collect($response)->contains($attributeData),
    );
});

it('should return the attribute by code', function () {
    $attribute = Attribute::first();

    $attributeData = [
        'code'              => $attribute->code,
        'type'              => $attribute->type,
        'validation'        => $attribute->validation,
        'regex_pattern'     => $attribute->regex_pattern,
        'is_required'       => $attribute->is_required,
        'is_unique'         => $attribute->is_unique,
        'value_per_locale'  => $attribute->value_per_locale,
        'value_per_channel' => $attribute->value_per_channel,
        'enable_wysiwyg'    => $attribute->enable_wysiwyg,
        'labels'            => $attribute->translations->pluck('name', 'locale')->filter()->toArray(),
    ];

    $this->withHeaders($this->headers)->json('GET', route('admin.api.attributes.get', $attributeData['code']))
        ->assertOk()
        ->assertJsonStructure([
            'code',
            'type',
            'validation',
            'regex_pattern',
            'is_required',
            'is_unique',
            'value_per_locale',
            'value_per_channel',
            'enable_wysiwyg',
            'labels',
        ])
        ->assertJson($attributeData);
});

it('should return 404 error when fetching attribute by code', function () {
    $this->withHeaders($this->headers)->json('GET', route('admin.api.attributes.get', 'non_existing_attribute_'))
        ->assertNotFound()
        ->assertJsonStructure([
            'success',
            'message',
        ]);
});

it('should create a new attribute successfully', function () {
    $data = [
        'code'              => 'testing_attribute_090_9',
        'type'              => 'text',
        'validation'        => null,
        'regex_pattern'     => null,
        'is_required'       => 0,
        'is_unique'         => 0,
        'value_per_locale'  => 0,
        'value_per_channel' => 1,
        'enable_wysiwyg'    => 0,
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attributes.store'), $data)
        ->assertCreated()
        ->assertJsonFragment(['success' => true, 'message' => trans('admin::app.catalog.attributes.create-success')]);

    $this->assertDatabaseHas($this->getFullTableName(Attribute::class), $data);
});

it('should create attributes with certain attribute types', function () {
    $attributeTypes = [
        'text',
        'textarea',
        'price',
        'boolean',
        'select',
        'multiselect',
        'datetime',
        'date',
        'image',
        'file',
        'checkbox',
    ];

    foreach ($attributeTypes as $type) {
        $data = [
            'code'              => 'testing_attribute_090_9'.$type,
            'type'              => $type,
            'validation'        => null,
            'regex_pattern'     => null,
            'is_required'       => 0,
            'is_unique'         => 0,
            'value_per_locale'  => 0,
            'value_per_channel' => 0,
            'enable_wysiwyg'    => 0,
        ];

        try {
            $this->withHeaders($this->headers)->json('POST', route('admin.api.attributes.store'), $data)
                ->assertCreated()
                ->assertJsonFragment(['success' => true, 'message' => trans('admin::app.catalog.attributes.create-success')]);

            $this->assertDatabaseHas($this->getFullTableName(Attribute::class), $data);
        } catch (Exception $e) {
            throw new Exception('Failed with attribute code: '.$code.'. '.$e->getMessage());
        }
    }
});

it('should create a unique attribute successfully', function () {
    $data = [
        'code'              => 'testing_attribute_090_9',
        'type'              => 'text',
        'validation'        => null,
        'regex_pattern'     => null,
        'is_required'       => 0,
        'is_unique'         => 1,
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'enable_wysiwyg'    => 0,
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attributes.store'), $data)
        ->assertCreated()
        ->assertJsonFragment(['success' => true, 'message' => trans('admin::app.catalog.attributes.create-success')]);

    $this->assertDatabaseHas($this->getFullTableName(Attribute::class), $data);
});

it('should return unique validation when creating with duplicate code', function () {
    Attribute::factory()->create(['code' => 'testing_attribute_00_0', 'type' => 'textarea']);

    $data = [
        'code'              => 'testing_attribute_00_0',
        'type'              => 'text',
        'validation'        => null,
        'regex_pattern'     => null,
        'is_required'       => 0,
        'is_unique'         => 0,
        'value_per_locale'  => 0,
        'value_per_channel' => 1,
        'enable_wysiwyg'    => 0,
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attributes.store'), $data)
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => 'Validation failed.', 'success' => false])
        ->assertJsonStructure([
            'errors' => [
                'code',
            ],
        ]);

    $this->assertDatabaseMissing($this->getFullTableName(Attribute::class), $data);
});

it('should not create attributes with certain codes', function () {
    $restrictedFields = [
        'channel',
        'locale',
        'sku',
        'type',
        'parent',
        'attribute_family',
        'configurable_attributes',
        'categories',
        'up_sells',
        'cross_sells',
        'related_products',
        'status',
    ];

    $data = [
        'type'              => 'text',
        'validation'        => null,
        'regex_pattern'     => null,
        'is_required'       => 0,
        'is_unique'         => 0,
        'value_per_locale'  => 0,
        'value_per_channel' => 1,
        'enable_wysiwyg'    => 0,
        'labels'            => [],
    ];

    foreach ($restrictedFields as $code) {
        $data['code'] = $code;

        try {
            $this->withHeaders($this->headers)->json('POST', route('admin.api.attributes.store'), $data)
                ->assertUnprocessable()
                ->assertJsonFragment(['message' => 'Validation failed.', 'success' => false])
                ->assertJsonStructure([
                    'errors' => [
                        'code',
                    ],
                ]);

            unset($data['labels']);

            $this->assertDatabaseMissing($this->getFullTableName(Attribute::class), $data);
        } catch (Exception $e) {
            throw new Exception('Failed with attribute code: '.$code.'. '.$e->getMessage());
        }
    }
});

it('should give required validation for code and type field when creating attribute', function () {
    $data = [
        'code'              => '',
        'type'              => '',
        'validation'        => null,
        'regex_pattern'     => null,
        'is_required'       => 0,
        'is_unique'         => 0,
        'value_per_locale'  => 0,
        'value_per_channel' => 1,
        'enable_wysiwyg'    => 0,
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attributes.store'), $data)
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => 'Validation failed.', 'success' => false])
        ->assertJsonStructure([
            'errors' => [
                'code',
                'type',
            ],
        ]);

    $this->assertDatabaseMissing($this->getFullTableName(Attribute::class), $data);
});

it('should give validation error when invalid type is added for creating attribute', function () {
    $data = [
        'code'              => 'testing_attribute',
        'type'              => 'rich_price_field',
        'validation'        => null,
        'regex_pattern'     => null,
        'is_required'       => 0,
        'is_unique'         => 0,
        'value_per_locale'  => 0,
        'value_per_channel' => 1,
        'enable_wysiwyg'    => 0,
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attributes.store'), $data)
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => 'Validation failed.', 'success' => false])
        ->assertJsonStructure([
            'errors' => [
                'type',
            ],
        ]);

    $this->assertDatabaseMissing($this->getFullTableName(Attribute::class), $data);
});

it('should give validation error when invalid validation type is given', function () {
    $data = [
        'code'              => 'testing_attribute',
        'type'              => 'text',
        'validation'        => 'no_zeros',
        'regex_pattern'     => null,
        'is_required'       => 0,
        'is_unique'         => 0,
        'value_per_locale'  => 0,
        'value_per_channel' => 1,
        'enable_wysiwyg'    => 0,
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attributes.store'), $data)
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => 'Validation failed.', 'success' => false])
        ->assertJsonStructure([
            'errors' => [
                'validation',
            ],
        ]);

    $this->assertDatabaseMissing($this->getFullTableName(Attribute::class), $data);
});

it('should create text attribute with these validation types', function () {
    $validationTypes = [
        'number',
        'email',
        'decimal',
        'url',
        'regex',
    ];

    $data = [
        'code'              => 'testing_attribute',
        'type'              => 'text',
        'validation'        => null,
        'regex_pattern'     => null,
        'is_required'       => 0,
        'is_unique'         => 0,
        'value_per_locale'  => 0,
        'value_per_channel' => 1,
        'enable_wysiwyg'    => 0,
    ];

    foreach ($validationTypes as $validation) {
        $data['code'] .= $validation;

        $data['validation'] = $validation;

        try {
            $this->withHeaders($this->headers)->json('POST', route('admin.api.attributes.store'), $data)
                ->assertCreated();

            $this->assertDatabaseHas($this->getFullTableName(Attribute::class), $data);
        } catch (Exception $e) {
            throw new Exception('Failed with validation type code: '.$validation.'. '.$e->getMessage());
        }
    }
});

it('should return 404 error when updating non existent attribute', function () {
    $data = [
        'code'              => 'non_existing_attribute_',
        'type'              => 'text',
        'validation'        => null,
        'regex_pattern'     => null,
        'is_required'       => 0,
        'is_unique'         => 0,
        'value_per_locale'  => 0,
        'value_per_channel' => 1,
        'enable_wysiwyg'    => 0,
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attributes.update', 'non_existing_attribute_'), $data)
        ->assertNotFound()
        ->assertJsonStructure([
            'success',
            'message',
        ]);
});

it('should update an attribute successfully', function () {
    $attribute = Attribute::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => 0]);

    $localeCode = Locale::where('status', 1)->first()->code;

    $data = [
        'validation'     => $attribute->validation,
        'regex_pattern'  => $attribute->regex_pattern,
        'is_required'    => $attribute->is_required,
        'enable_wysiwyg' => 1,
        'labels'         => [
            $localeCode => 'Test Label',
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attributes.update', $attribute->code), $data)
        ->assertOk()
        ->assertJsonFragment(['message' => trans('admin::app.catalog.attributes.update-success')]);

    $this->assertDatabaseHas($this->getFullTableName(Attribute::class), [
        'code'           => $attribute->code,
        'type'           => 'textarea',
        'enable_wysiwyg' => 1,
    ]);

    $this->assertDatabaseHas($this->getFullTableName(AttributeTranslation::class), [
        'attribute_id' => $attribute->id,
        'locale'       => $localeCode,
        'name'         => 'Test Label',
    ]);
});

it('should not update code,type,value_per_locale,value_per_channel and is_unique fields when updating an attribute', function () {
    $attribute = Attribute::factory()->create([
        'type'              => 'textarea',
        'value_per_locale'  => 1,
        'value_per_channel' => 1,
        'is_unique'         => 1,
    ]);

    $data = [
        'code'              => 'new_code_for_attribute',
        'type'              => 'price',
        'validation'        => $attribute->validation,
        'regex_pattern'     => $attribute->regex_pattern,
        'is_required'       => $attribute->is_required,
        'is_unique'         => 0,
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
    ];

    // Since Issue #730 / #734, sending any of the immutable fields in a PUT body returns 422.
    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attributes.update', $attribute->code), $data)
        ->assertStatus(422);

    // The stored attribute is untouched.
    $this->assertDatabaseHas($this->getFullTableName(Attribute::class), [
        'code'              => $attribute->code,
        'type'              => 'textarea',
        'value_per_locale'  => 1,
        'value_per_channel' => 1,
        'is_unique'         => 1,
    ]);
});

it('should return list of attribute options for an attribute with option type', function () {
    $attribute = Attribute::factory()->create(['code' => 'select_type_test_attribute', 'type' => 'select']);

    $response = $this->withHeaders($this->headers)->json('GET', route('admin.api.attribute_options.get', $attribute->code))
        ->assertOK()
        ->assertJsonStructure([
            '*' => [
                'code',
                'sort_order',
                'labels',
            ],
        ])
        ->json();

    $attributeOptions = $attribute->options()->orderBy('sort_order');

    $this->assertEquals(count($response), $attributeOptions->count());

    $option = $attributeOptions->first();

    $this->assertEquals($response[0], [
        'code'       => $option->code,
        'sort_order' => $option->sort_order,
        'labels'     => $option->translations()->pluck('label', 'locale')->toArray(),
    ]);
});

it('should return 404 error when non existent attribute code is used while creating attribute options', function () {
    $data = [
        [
            'code'       => 'option_1',
            'sort_order' => 1,
        ], [
            'code'       => 'option_1',
            'sort_order' => 1,
        ],
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attribute_options.store_option', 'non_existent_attribute_'), $data)
        ->assertNotFound();
});

it('should return required validation for attribute option code', function () {
    $attribute = Attribute::factory()->create(['code' => 'select_type_test_attribute', 'type' => 'multiselect']);

    $data = [
        [
            'code'       => '',
            'sort_order' => 1,
        ],
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attribute_options.store_option', $attribute->code), $data)
        ->assertUnprocessable()
        ->assertJsonStructure([
            'errors' => [
                '*' => [
                    'code',
                ],
            ],
        ]);
});

it('should return unique code validation for attribute options', function () {
    $attribute = Attribute::factory()->create(['code' => 'select_type_test_attribute', 'type' => 'select']);

    $data = [
        [
            'code'       => 'option_1',
            'sort_order' => 1,
        ], [
            'code'       => 'option_1',
            'sort_order' => 1,
        ],
    ];

    $response = $this->withHeaders($this->headers)->json('POST', route('admin.api.attribute_options.store_option', $attribute->code), $data)
        ->assertUnprocessable()
        ->assertJsonStructure([
            'errors' => [
                '*' => [
                    'code',
                ],
            ],
        ]);
});

it('should store attribute options for an attribute successfully', function () {
    $attribute = Attribute::factory()->create(['code' => 'select_type_test_attribute', 'type' => 'checkbox']);

    $firstOption = $attribute->options()->first();

    $data = [
        [
            'code'       => 'option_1',
            'sort_order' => 1,
        ], [
            'code'       => 'option_2',
            'sort_order' => 2,
        ],
    ];

    $response = $this->withHeaders($this->headers)->json('POST', route('admin.api.attribute_options.store_option', $attribute->code), $data)
        ->assertCreated()
        ->assertJsonFragment([
            'success' => true,
            'message' => trans('admin::app.catalog.attribute-options.create-success'),
        ]);

    $this->assertModelWise([
        AttributeOption::class => [
            [
                'attribute_id' => $attribute->id,
                'code'         => 'option_1',
                'sort_order'   => 1,
            ], [
                'attribute_id' => $attribute->id,
                'code'         => 'option_2',
                'sort_order'   => 2,
            ], [
                'attribute_id' => $attribute->id,
                'code'         => $firstOption->code,
                'sort_order'   => $firstOption->sort_order,
            ],
        ],
    ]);
});

it('should return 404 error when non existent attribute code is used while updating attribute options', function () {
    $data = [
        [
            'code'       => 'option_1',
            'sort_order' => 1,
        ], [
            'code'       => 'option_1',
            'sort_order' => 1,
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attribute_options.update_option', 'non_existent_attribute_'), $data)
        ->assertNotFound();
});

it('should return required validation for attribute option code when updating', function () {
    $attribute = Attribute::factory()->create(['code' => 'select_type_test_attribute', 'type' => 'multiselect']);

    $data = [
        [
            'code'       => '',
            'sort_order' => 1,
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attribute_options.update_option', $attribute->code), $data)
        ->assertUnprocessable()
        ->assertJsonStructure([
            'errors' => [
                '*' => [
                    'code',
                ],
            ],
        ]);
});

it('should update attribute options for an attribute successfully', function () {
    $attribute = Attribute::factory()->create(['code' => 'select_type_test_attribute', 'type' => 'multiselect']);

    $localeCode = Locale::where('status', 1)->first()->code;

    $firstOption = $attribute->options->first();

    $data = [
        [
            'code'       => $firstOption->code,
            'sort_order' => 1,
            'labels'     => [
                $localeCode => 'New Label',
            ],
        ], [
            'code'       => 'option_2',
            'sort_order' => 2,
            'labels'     => [
                $localeCode => 'New Label for option_2',
            ],
        ],
    ];

    $response = $this->withHeaders($this->headers)->json('PUT', route('admin.api.attribute_options.update_option', $attribute->code), $data)
        ->assertOk()
        ->assertJsonFragment([
            'success' => true,
            'message' => trans('admin::app.catalog.attribute-options.update-success'),
        ]);

    $this->assertModelWise([
        AttributeOption::class => [
            [
                'attribute_id' => $attribute->id,
                'code'         => 'option_2',
                'sort_order'   => 2,
            ], [
                'attribute_id' => $attribute->id,
                'code'         => $firstOption->code,
                'sort_order'   => 1,
            ],
        ],
    ]);

    $attribute->refresh();

    $newOption = $attribute->options()->where('code', 'option_2')->first();

    $this->assertInstanceOf(AttributeOption::class, $newOption);

    $this->assertModelWise([
        AttributeOptionTranslation::class => [
            [
                'attribute_option_id' => $firstOption->id,
                'locale'              => $localeCode,
                'label'               => 'New Label',
            ], [
                'attribute_option_id' => $newOption->id,
                'locale'              => $localeCode,
                'label'               => 'New Label for option_2',
            ],
        ],
    ]);
});

it('should store a single attribute option sent as one object instead of an array', function () {
    $attribute = Attribute::factory()->create(['code' => 'single_object_store_attribute', 'type' => 'checkbox']);

    $localeCode = Locale::where('status', 1)->first()->code;

    $data = [
        'code'       => 'single_option',
        'sort_order' => 1,
        'labels'     => [
            $localeCode => 'Single Option',
        ],
    ];

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attribute_options.store_option', $attribute->code), $data)
        ->assertCreated()
        ->assertJsonFragment([
            'success' => true,
            'message' => trans('admin::app.catalog.attribute-options.create-success'),
        ]);

    $this->assertModelWise([
        AttributeOption::class => [
            [
                'attribute_id' => $attribute->id,
                'code'         => 'single_option',
                'sort_order'   => 1,
            ],
        ],
    ]);
});

it('should update a single attribute option sent as one object instead of an array', function () {
    $attribute = Attribute::factory()->create(['code' => 'single_object_update_attribute', 'type' => 'multiselect']);

    $localeCode = Locale::where('status', 1)->first()->code;

    $data = [
        'code'       => 'single_option',
        'sort_order' => 1,
        'labels'     => [
            $localeCode => 'Single Option',
        ],
    ];

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attribute_options.update_option', $attribute->code), $data)
        ->assertOk()
        ->assertJsonFragment([
            'success' => true,
            'message' => trans('admin::app.catalog.attribute-options.update-success'),
        ]);

    $this->assertModelWise([
        AttributeOption::class => [
            [
                'attribute_id' => $attribute->id,
                'code'         => 'single_option',
                'sort_order'   => 1,
            ],
        ],
    ]);
});

it('should return validation errors when attribute options are sent as a list of strings on store', function () {
    $attribute = Attribute::factory()->create(['code' => 'malformed_store_attribute', 'type' => 'select']);

    $this->withHeaders($this->headers)->json('POST', route('admin.api.attribute_options.store_option', $attribute->code), ['bainbridge'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['0']);

    $this->assertDatabaseMissing('attribute_options', [
        'attribute_id' => $attribute->id,
        'code'         => 'bainbridge',
    ]);
});

it('should return validation errors when attribute options are sent as a list of strings on update', function () {
    $attribute = Attribute::factory()->create(['code' => 'malformed_update_attribute', 'type' => 'select']);

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attribute_options.update_option', $attribute->code), [1, 2])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['0', '1']);
});

it('should return required validation when a single attribute option is updated without a code', function () {
    $attribute = Attribute::factory()->create(['code' => 'missing_code_update_attribute', 'type' => 'select']);

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attribute_options.update_option', $attribute->code), ['sort_order' => 1])
        ->assertUnprocessable()
        ->assertJsonStructure([
            'errors' => [
                '*' => [
                    'code',
                ],
            ],
        ]);
});

it('should only update the option of the requested attribute when another attribute shares the option code', function () {
    $otherAttribute = Attribute::factory()->create(['code' => 'shared_code_other_attribute', 'type' => 'select']);
    $attribute = Attribute::factory()->create(['code' => 'shared_code_target_attribute', 'type' => 'select']);

    $otherOption = AttributeOption::factory()->create([
        'attribute_id' => $otherAttribute->id,
        'code'         => 'shared',
        'sort_order'   => 1,
    ]);

    $option = AttributeOption::factory()->create([
        'attribute_id' => $attribute->id,
        'code'         => 'shared',
        'sort_order'   => 1,
    ]);

    $localeCode = Locale::where('status', 1)->first()->code;

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attribute_options.update_option', $attribute->code), [
        'code'       => 'shared',
        'sort_order' => 7,
        'labels'     => [
            $localeCode => 'Scoped Label',
        ],
    ])
        ->assertOk();

    $this->assertDatabaseHas('attribute_options', [
        'id'         => $option->id,
        'sort_order' => 7,
    ]);

    $this->assertDatabaseHas('attribute_option_translations', [
        'attribute_option_id' => $option->id,
        'locale'              => $localeCode,
        'label'               => 'Scoped Label',
    ]);

    $this->assertDatabaseHas('attribute_options', [
        'id'         => $otherOption->id,
        'sort_order' => 1,
    ]);

    $this->assertDatabaseMissing('attribute_option_translations', [
        'attribute_option_id' => $otherOption->id,
        'label'               => 'Scoped Label',
    ]);
});

it('should create the option under the requested attribute when the code only exists under another attribute', function () {
    $otherAttribute = Attribute::factory()->create(['code' => 'foreign_code_other_attribute', 'type' => 'select']);
    $attribute = Attribute::factory()->create(['code' => 'foreign_code_target_attribute', 'type' => 'select']);

    $otherOption = AttributeOption::factory()->create([
        'attribute_id' => $otherAttribute->id,
        'code'         => 'foreign_only',
        'sort_order'   => 1,
    ]);

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.attribute_options.update_option', $attribute->code), [
        'code'       => 'foreign_only',
        'sort_order' => 4,
    ])
        ->assertOk();

    $this->assertDatabaseHas('attribute_options', [
        'attribute_id' => $attribute->id,
        'code'         => 'foreign_only',
        'sort_order'   => 4,
    ]);

    $this->assertDatabaseHas('attribute_options', [
        'id'           => $otherOption->id,
        'attribute_id' => $otherAttribute->id,
        'sort_order'   => 1,
    ]);
});

it('should successfully upload an image swatch', function () {
    $attribute = Attribute::factory()->create([
        'code'        => 'color_attribute',
        'type'        => 'select',
        'swatch_type' => 'image',
    ]);

    $option = AttributeOption::factory()->create([
        'attribute_id' => $attribute->id,
        'code'         => 'red_option',
    ]);

    $file = UploadedFile::fake()->image('swatch.jpg');

    $response = $this->withHeaders($this->headers)->postJson(
        route('admin.api.media-files.attribute.options.store'),
        [
            'attribute_code' => $attribute->code,
            'code'           => $option->code,
            'file'           => $file,
        ]
    );

    $response->assertOk()
        ->assertJsonStructure([
            'success',
            'message',
            'data' => ['code', 'swatch_value', 'swatch_value_url'],
        ]);

    $option->refresh();

    expect($option->swatch_value)->not->toBeNull();
    expect($option->swatch_value_url)->toContain('storage');
});

it('should reject a swatch whose image content uses an active-content filename', function () {
    $attribute = Attribute::factory()->create([
        'code'        => 'secure_color_attribute',
        'type'        => 'select',
        'swatch_type' => 'image',
    ]);

    $option = AttributeOption::factory()->create([
        'attribute_id' => $attribute->id,
        'code'         => 'secure_red_option',
    ]);

    $this->withHeaders($this->headers)->postJson(
        route('admin.api.media-files.attribute.options.store'),
        [
            'attribute_code' => $attribute->code,
            'code'           => $option->code,
            'file'           => UploadedFile::fake()->image('swatch.html'),
        ]
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);
});

it('should return validation error for missing file', function () {
    $attribute = Attribute::factory()->create([
        'code'        => 'color_attribute',
        'type'        => 'select',
        'swatch_type' => 'image',
    ]);

    $option = AttributeOption::factory()->create([
        'attribute_id' => $attribute->id,
        'code'         => 'red_option',
    ]);

    $response = $this->withHeaders($this->headers)->postJson(
        route('admin.api.media-files.attribute.options.store'),
        [
            'attribute_code' => $attribute->code,
            'code'           => $option->code,
        ]
    );

    $response->assertStatus(422)
        ->assertJsonStructure([
            'message',
            'errors' => ['file'],
        ]);

});

it('should return error if attribute does not exist', function () {
    $response = $this->withHeaders($this->headers)->postJson(
        route('admin.api.media-files.attribute.options.store'),
        [
            'attribute_code' => 'non_existing_attr',
            'code'           => 'option_code',
            'file'           => UploadedFile::fake()->image('swatch.jpg'),
        ]
    );

    $response->assertStatus(422)
        ->assertJsonStructure([
            'message',
            'errors' => ['code', 'attribute_code'],
        ]);

});

it('should return error if attribute option does not exist', function () {
    $attribute = Attribute::factory()->create([
        'code'        => 'color_attribute',
        'type'        => 'select',
        'swatch_type' => 'image',
    ]);

    $response = $this->withHeaders($this->headers)->postJson(
        route('admin.api.media-files.attribute.options.store'),
        [
            'attribute_code' => $attribute->code,
            'code'           => 'non_existing_option',
            'file'           => UploadedFile::fake()->image('swatch.jpg'),
        ]
    );

    $response->assertStatus(422)
        ->assertJsonStructure([
            'message',
            'errors' => ['code'],
        ]);

});

it('should return validation error if swatch_type is not image', function () {
    $attribute = Attribute::factory()->create([
        'code'        => 'color_attribute',
        'type'        => 'select',
        'swatch_type' => 'color',
    ]);

    $option = AttributeOption::factory()->create([
        'attribute_id' => $attribute->id,
        'code'         => 'red_option',
    ]);

    $response = $this->withHeaders($this->headers)->postJson(
        route('admin.api.media-files.attribute.options.store'),
        [
            'attribute_code' => $attribute->code,
            'code'           => $option->code,
            'file'           => UploadedFile::fake()->image('swatch.jpg'),
        ]
    );

    $response->assertStatus(422)
        ->assertJsonStructure(['errors' => ['file']]);
});

it('rejects a non-string attribute type on create', function (mixed $type): void {
    $code = 'bad_type_'.uniqid();

    $this->withHeaders($this->headers)
        ->postJson(route('admin.api.attributes.store'), ['code' => $code, 'type' => $type])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type');

    expect(Attribute::where('code', $code)->exists())->toBeFalse();
})->with([
    'boolean true' => true,
    'integer'      => 1,
    'array'        => [['text']],
]);
