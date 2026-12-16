<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Core\Facades\ElasticSearch;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;

beforeEach(function () {
    config([
        'elasticsearch.enabled'                     => true,
        'elasticsearch.prefix'                      => 'testing',
        'elasticsearch.connection'                  => 'default',
        'elasticsearch.connections.default.hosts.0' => 'testhost:9200',
    ]);

    $elasticClientMock = Mockery::mock('Webkul\ElasticSearch\Client\Fake\FakeElasticClient');

    ElasticSearch::shouldReceive('makeConnection')
        ->andReturn($elasticClientMock);

    $this->loginAsAdmin();
});

it('should return the product grid data with default sort order when Elasticsearch is enabled', function () {
    $data = [
        [
            'pagination' => [
                'page'     => 1,
                'per_page' => 10,
            ],
        ],
    ];

    $sortData = [
        'updated_at' => [
            'order'         => 'desc',
            'missing'       => '_last',
            'unmapped_type' => 'keyword',
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($sortData) {
            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('sort');
            expect($args['body']['sort'])->toBeArray();
            expect($args['body']['sort'])->toEqual($sortData);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by SKU using Elasticsearch', function () {
    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],

        'filters' => [
            'sku' => ['testSku123'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'wildcard' => [
                                        'sku' => [
                                            'value'            => '*testsku123*',
                                            'case_insensitive' => true,
                                            'rewrite'          => 'top_terms_1024',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by type using Elasticsearch', function () {
    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],

        'filters' => [
            'type' => [ProductType::Simple->value],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'terms' => [
                                        'type' => [ProductType::Simple->value],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by attribute family using Elasticsearch', function () {
    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],

        'filters' => [
            'attribute_family' => [1],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'terms' => [
                                        'attribute_family_id' => [1],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by ID using Elasticsearch', function () {
    $data = [
        'managedColumns' => ['product_id'],

        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],

        'filters' => [
            'product_id' => [
                11,
            ],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'terms' => [
                                        'id' => [11],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by parent using Elasticsearch', function () {
    config(['elasticsearch.enabled' => false]);

    $productId = Product::factory()->configurable()->withVariantProduct()->create([
        'sku' => 'test-sku',
    ])?->id;

    config(['elasticsearch.enabled' => true]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],

        'managedColumns' => ['parent'],

        'filters' => [
            'parent' => ['test-sku'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($productId) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'terms' => [
                                        'parent_id' => [$productId],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by created_at using Elasticsearch', function () {
    $this->loginAsAdmin();

    config(['elasticsearch.enabled' => true]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => ['created_at'],

        'filters' => [
            'created_at' => [['2025-01-01', '2025-12-31']],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'range' => [
                                        'created_at' => [
                                            'gte' => '2025-01-01T00:00:01+00:00',
                                            'lte' => '2025-12-31T23:59:59+00:00',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by updated_at using Elasticsearch', function () {
    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => ['updated_at'],

        'filters' => [
            'updated_at' => [['2025-01-01', '2025-12-31']],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'range' => [
                                        'updated_at' => [
                                            'gte' => '2025-01-01T00:00:01+00:00',
                                            'lte' => '2025-12-31T23:59:59+00:00',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by text attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'text_attribute',
        'type'              => 'text',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => ['test_value', 'test_value2'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'bool' => [
                                        'should'               => [
                                            [
                                                'match_phrase_prefix' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'query'          => 'test_value',
                                                        'max_expansions' => 1000,
                                                    ],
                                                ],
                                            ],
                                            [
                                                'match_phrase_prefix' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'query'          => 'test_value2',
                                                        'max_expansions' => 1000,
                                                    ],
                                                ],
                                            ],
                                        ],
                                        'minimum_should_match' => 1,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by textarea attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'textarea_attribute',
        'type'              => 'textarea',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => ['test_value'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'match_phrase_prefix' => [
                                        'values.common.'.$attribute->code.'-'.$attribute->type => [
                                            'query'          => 'test_value',
                                            'max_expansions' => 1000,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by price attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'price_attribute',
        'type'              => 'price',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => [['USD', '67']],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'term' => [
                                        'values.common.'.$attribute->code.'-'.$attribute->type.'.USD' => '67',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');
            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by boolean attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'boolean_attribute',
        'type'              => 'boolean',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => [true],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'terms' => [
                                        'values.common.'.$attribute->code.'-'.$attribute->type => [true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');
            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by select attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'select_attribute',
        'type'              => 'select',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => ['option1'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'terms' => [
                                        'values.common.'.$attribute->code.'-'.$attribute->type => ['option1'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');
            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by multiselect attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'multiselect_attribute',
        'type'              => 'multiselect',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => ['option1', 'option2'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'bool' => [
                                        'should'               => [
                                            [
                                                'wildcard' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'value'   => '*option1*',
                                                        'rewrite' => 'top_terms_1024',
                                                    ],
                                                ],
                                            ],
                                            [
                                                'wildcard' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'value'   => '*option2*',
                                                        'rewrite' => 'top_terms_1024',
                                                    ],
                                                ],
                                            ],
                                        ],
                                        'minimum_should_match' => 1,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');
            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});
it('should filter products by date attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'datetime_attribute',
        'type'              => 'date',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => [['2025-01-01', '2025-12-31']],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'range' => [
                                        'values.common.'.$attribute->code.'-'.$attribute->type => [
                                            'gte' => '2025-01-01',
                                            'lte' => '2025-12-31',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');
            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by datetime attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'datetime_attribute',
        'type'              => 'datetime',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => [['2025-01-01 00:00:00', '2025-12-31 23:59:59']],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'range' => [
                                        'values.common.'.$attribute->code.'-'.$attribute->type => [
                                            'gte' => '2025-01-01 00:00:00',
                                            'lte' => '2025-12-31 23:59:59',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');
            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by image attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'image_attribute',
        'type'              => 'image',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => ['image1.jpg'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'bool' => [
                                        'should' => [
                                            [
                                                'wildcard' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'value'   => '*image1.jpg*',
                                                        'rewrite' => 'top_terms_1024',
                                                    ],
                                                ],
                                            ],
                                        ],
                                        'minimum_should_match' => 1,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');
            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by file attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'file_attribute',
        'type'              => 'file',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => ['file1.pdf'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'bool' => [
                                        'should' => [
                                            [
                                                'wildcard' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'value'   => '*file1.pdf*',
                                                        'rewrite' => 'top_terms_1024',
                                                    ],
                                                ],
                                            ],
                                        ],
                                        'minimum_should_match' => 1,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');
            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by checkbox attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'checkbox_attribute',
        'type'              => 'checkbox',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => ['option1', 'option2'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'bool' => [
                                        'should'               => [
                                            [
                                                'wildcard' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'value'   => '*option1*',
                                                        'rewrite' => 'top_terms_1024',
                                                    ],
                                                ],
                                            ],
                                            [
                                                'wildcard' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'value'   => '*option2*',
                                                        'rewrite' => 'top_terms_1024',
                                                    ],
                                                ],
                                            ],
                                        ],
                                        'minimum_should_match' => 1,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should filter products by gallery attribute using Elasticsearch', function () {
    $attribute = Attribute::factory()->create([
        'code'              => 'gallery_attribute',
        'type'              => 'gallery',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'is_filterable'     => 1,
    ]);

    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
        'managedColumns' => [$attribute->code],
        'filters'        => [
            $attribute->code => ['image1.jpg', 'image2.jpg'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) use ($attribute) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'bool' => [
                                        'should' => [
                                            [
                                                'wildcard' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'value'   => '*image1.jpg*',
                                                        'rewrite' => 'top_terms_1024',
                                                    ],
                                                ],
                                            ], [
                                                'wildcard' => [
                                                    'values.common.'.$attribute->code.'-'.$attribute->type => [
                                                        'value'   => '*image2.jpg*',
                                                        'rewrite' => 'top_terms_1024',
                                                    ],
                                                ],
                                            ],
                                        ],
                                        'minimum_should_match' => 1,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

it('should fall back to database query when Elasticsearch throws an exception on product grid', function () {
    config(['elasticsearch.enabled' => false]);
    Product::factory()->create(['sku' => 'fallback-test-sku']);
    config(['elasticsearch.enabled' => true]);

    ElasticSearch::shouldReceive('search')
        ->once()
        ->andThrow(new Exception('No alive nodes found in your cluster'));

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],
    ]);

    $response->assertOk();
    expect($response->json())->toHaveKey('records');
});

it('should filter products by uppercase SKU using Elasticsearch (case-insensitive)', function () {
    $data = [
        'pagination' => [
            'page'     => 1,
            'per_page' => 10,
        ],

        'filters' => [
            'sku' => ['TESTSKU123'],
        ],
    ];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function ($args) {
            $expectedQuery = [
                'constant_score' => [
                    'filter' => [
                        'bool' => [
                            'filter' => [
                                [
                                    'wildcard' => [
                                        'sku' => [
                                            'value'            => '*testsku123*',
                                            'case_insensitive' => true,
                                            'rewrite'          => 'top_terms_1024',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            expect($args)->toBeArray();
            expect($args)->toHaveKey('index');
            expect($args)->toHaveKey('body');
            expect($args['body'])->toHaveKey('query');

            expect($args['body']['query'])->toEqual($expectedQuery);

            return true;
        })
        ->andReturn([
            'hits' => [
                'total' => 0,
                'hits'  => [],
            ],
            '_scroll_id' => '83h84747',
        ]);

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.products.index'), $data);

    $response->assertOk();
});

/**
 * Request the grid sorted by an attribute and return the sort clause sent to Elasticsearch.
 */
function elasticSortSentFor(string $code, string $order): array
{
    $sent = [];

    ElasticSearch::shouldReceive('search')
        ->once()
        ->withArgs(function (array $args) use (&$sent): bool {
            $sent = $args['body']['sort'];

            return true;
        })
        ->andReturn(['hits' => ['total' => 0, 'hits' => []]]);

    test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->json('GET', route('admin.catalog.products.index'), ['sort' => ['column' => $code, 'order' => $order]])
        ->assertOk();

    return $sent;
}

it('should send a numeric script sort for number and decimal validated text attributes', function (string $validation, string $order): void {
    $attribute = Attribute::factory()->create(['type' => 'text', 'validation' => $validation]);

    $sort = elasticSortSentFor($attribute->code, $order);

    expect($sort)->toHaveKey('_script')
        ->and($sort['_script']['type'])->toBe('number')
        ->and($sort['_script']['order'])->toBe($order)
        ->and($sort['_script']['script']['params']['field'])->toBe('values.common.'.$attribute->code.'-text.keyword');
})->with(['number', 'decimal'])->with(['asc', 'desc']);

it('should send a keyword sort for text attributes without numeric validation', function (?string $validation): void {
    $attribute = Attribute::factory()->create(['type' => 'text', 'validation' => $validation]);

    expect(elasticSortSentFor($attribute->code, 'asc'))->toEqual([
        'values.common.'.$attribute->code.'-text.keyword' => [
            'order'         => 'asc',
            'missing'       => '_last',
            'unmapped_type' => 'keyword',
        ],
    ]);
})->with([null, 'email', 'url']);

it('should send a numeric script sort on the base value for measurement attributes', function (): void {
    $attribute = Attribute::factory()->create(['type' => Attribute::MEASUREMENT_FIELD_TYPE]);

    $sort = elasticSortSentFor($attribute->code, 'desc');

    expect($sort['_script']['script']['params']['field'])
        ->toBe('values.common.'.$attribute->code.'-measurement.base_data');
});
