<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\OptionCreator;
use Webkul\SmartImport\Sources\NameSource;
use Webkul\SmartImport\Transforms\StripLinkTransform;

it('drops the address behind a linked value', function (string $value, string $expected): void {
    expect((new StripLinkTransform)->apply($value, []))->toBe($expected);
})->with([
    'one link'      => ['Black (https://app.test/p/Black-1?pvs=21)', 'Black'],
    'several links' => ['A (https://app.test/a), B (https://app.test/b)', 'A, B'],
    'other bracket' => ['Luggage (S) + Tote', 'Luggage (S) + Tote'],
    'bare address'  => ['https://app.test/a', 'https://app.test/a'],
]);

it('matches a column whose name ends in a known one', function (): void {
    expect(app(NameSource::class)->match(['Final SKU' => ['A-1']], 'default'))->toBe(['Final SKU' => 'sku']);
});

it('does not guess between two such columns, nor use another party\'s number', function (): void {
    expect(app(NameSource::class)->match(['Final SKU' => ['A-1'], 'Draft SKU' => ['A-2']], 'default'))->toBe([])
        ->and(app(NameSource::class)->match(['Supplier SKU' => ['A-1']], 'default'))->toBe([]);
});

it('does not map a column of bare addresses to categories', function (): void {
    expect(app(NameSource::class)->match(['Product Category' => ['https://app.test/1']], 'default'))->toBe([]);
});

it('creates missing options with codes that keep decimals apart', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'select']);
    $existing = AttributeOption::query()->where('attribute_id', $attribute->id)->pluck('id');

    $this->mock(Targets::class)->shouldReceive('all')->andReturn([[
        'id'     => $attribute->code, 'label' => $attribute->code, 'kind' => 'attribute', 'type' => 'select', 'key' => $attribute->id,
        'unique' => false, 'required' => false, 'per_locale' => false, 'per_channel' => false,
    ]]);

    $problem = fn (string $value): array => ['code' => 'unknown_option', 'column' => $attribute->code, 'value' => $value, 'rows' => 1];

    $run = new SmartImportRun([
        'definition' => ['defaults' => ['family' => 'default', 'locale' => 'en_US']],
        'totals'     => ['problems' => [$problem('7.5'), $problem('75'), $problem('Known')]],
    ]);

    app(OptionCreator::class)->create($run, [['column' => $attribute->code, 'value' => 'Known', 'option' => 'other']]);

    expect(AttributeOption::query()->where('attribute_id', $attribute->id)->whereNotIn('id', $existing)->orderBy('id')->pluck('code')->all())->toBe(['7_5', '75']);
});
