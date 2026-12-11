<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Measurement\Repositories\AttributeMeasurementRepository;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\ScopedName;
use Webkul\SmartImport\Media\MediaStores;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\DefinitionBuilder;
use Webkul\SmartImport\Sources\NameSource;

beforeEach(function (): void {
    $attributes = [
        'sku'         => Attribute::factory()->make(['code' => 'sku', 'type' => 'text', 'value_per_locale' => 0, 'value_per_channel' => 0]),
        'name'        => Attribute::factory()->make(['code' => 'name', 'type' => 'text', 'value_per_locale' => 1, 'value_per_channel' => 0]),
        'description' => Attribute::factory()->make(['code' => 'description', 'type' => 'textarea', 'value_per_locale' => 1, 'value_per_channel' => 1]),
        'price'       => Attribute::factory()->make(['code' => 'price', 'type' => 'price', 'value_per_locale' => 0, 'value_per_channel' => 0]),
        'brand'       => Attribute::factory()->make(['code' => 'brand', 'type' => 'text', 'value_per_locale' => 0, 'value_per_channel' => 0]),
    ];

    $catalog = Mockery::mock(Catalog::class, [
        resolve(AttributeFamilyRepository::class),
        resolve(ChannelRepository::class),
        resolve(AttributeMeasurementRepository::class),
        resolve(MediaStores::class),
    ])->makePartial();

    $catalog->shouldReceive('channels')->andReturn([
        'ecommerce' => ['locales' => ['en_US', 'en_GB', 'de_DE'], 'currencies' => ['USD', 'EUR']],
        'print'     => ['locales' => ['fr_FR'], 'currencies' => ['EUR']],
    ]);
    $catalog->shouldReceive('attributes')->andReturn($attributes);

    $this->instance(Catalog::class, $catalog);
});

it('reads the scope a column name ends in', function (string $column, array $expected): void {
    expect(app(ScopedName::class)->split($column))->toBe($expected);
})->with([
    'locale in brackets'      => ['Name (de_DE)', ['Name', ['locale' => 'de_DE']]],
    'locale with a hyphen'    => ['name-de-DE', ['name', ['locale' => 'de_DE']]],
    'locale and channel'      => ['description-fr_FR-print', ['description', ['channel' => 'print', 'locale' => 'fr_FR']]],
    'bare language'           => ['Beschreibung DE', ['Beschreibung', ['locale' => 'de_DE']]],
    'language of two locales' => ['Name EN', ['Name EN', []]],
    'currency'                => ['Price [EUR]', ['Price', ['currency' => 'EUR']]],
    'nothing to read'         => ['Status', ['Status', []]],
]);

it('reads a very long column name in time proportional to its length', function (): void {
    $column = 'x'.str_repeat(' ', 200000).'de!';

    $started = microtime(true);

    expect(app(ScopedName::class)->split($column))->toBe([trim($column), []])
        ->and(microtime(true) - $started)->toBeLessThan(1.0);
});

it('keeps only a scope the field takes values per', function (string $column, string $target, array $expected): void {
    expect(app(ScopedName::class)->of($column, 'default', $target))->toBe($expected);
})->with([
    'per-locale field'          => ['Name (de_DE)', 'name', ['locale' => 'de_DE']],
    'field of no locale'        => ['Brand DE', 'brand', []],
    'locale of another channel' => ['description-fr_FR-ecommerce', 'description', []],
    'currency of a price'       => ['Price EUR', 'price', ['currency' => 'EUR']],
    'not an attribute'          => ['Category DE', 'categories', []],
]);

it('maps one field from columns of several locales', function (): void {
    $matches = app(NameSource::class)->match([
        'Name'         => ['Shirt'],
        'Name (de_DE)' => ['Hemd'],
        'Name FR'      => ['Chemise'],
        'Name de_DE'   => ['Oberteil'],
        'Brand DE'     => ['Acme'],
    ], 'default');

    expect($matches)->toBe(['Name' => 'name', 'Name (de_DE)' => 'name', 'Name FR' => 'name']);
});

it('keeps the scope chosen for a column, else the one its name ends in', function (): void {
    $run = new SmartImportRun([
        'analysis'   => ['columns' => [['column' => 'SKU'], ['column' => 'Name (de_DE)'], ['column' => 'Title']]],
        'definition' => [
            'targets'  => [['from' => 'Title', 'to' => 'name', 'locale' => 'fr_FR']],
            'defaults' => ['family' => 'default', 'channel' => 'ecommerce', 'locale' => 'en_US', 'currency' => 'USD'],
        ],
    ]);

    $targets = fn (array $scopes): array => array_map(
        fn (array $target): array => array_diff_key($target, ['transforms' => true]),
        app(DefinitionBuilder::class)->fromColumns($run, [
            'columns'           => ['sku', 'name', 'name'],
            'scopes'            => $scopes,
            'family'            => 'default',
            'channel'           => 'ecommerce',
            'locale'            => 'en_US',
            'currency'          => 'USD',
            'axes'              => [],
            'fill_group'        => false,
            'skipped'           => [],
            'create_attributes' => false,
        ])['targets'],
    );

    expect($targets([]))->toBe([
        ['from' => 'SKU', 'to' => 'sku'],
        ['from' => 'Name (de_DE)', 'to' => 'name', 'locale' => 'de_DE'],
        ['from' => 'Title', 'to' => 'name', 'locale' => 'fr_FR'],
    ])->and($targets([1 => ['locale' => 'en_GB'], 2 => []]))->toBe([
        ['from' => 'SKU', 'to' => 'sku'],
        ['from' => 'Name (de_DE)', 'to' => 'name', 'locale' => 'en_GB'],
        ['from' => 'Title', 'to' => 'name'],
    ]);
});
