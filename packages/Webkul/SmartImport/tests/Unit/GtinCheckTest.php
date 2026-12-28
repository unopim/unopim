<?php

use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Checks\GtinCheck;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\RecipeFactory;

it('warns about a barcode two rows share unless the attribute is unique', function (bool $unique, string $level): void {
    $catalog = $this->mock(Catalog::class);
    $catalog->shouldReceive('attributes')->andReturn(['ean' => (object) ['is_unique' => $unique ? 1 : 0]]);
    $catalog->shouldReceive('ownersFor')->once()->with(['ean' => ['6411501111166', '6411501111166']])->andReturn([]);

    $run = SmartImportRun::query()->create(['file_name' => 'supplier.xlsx', 'state' => RunState::Checking]);
    $recipe = app(RecipeFactory::class)->make(['version' => 1, 'targets' => [['from' => 'EAN', 'to' => 'ean']], 'defaults' => ['family' => 'default']]);

    $row = fn (string $sku): SmartImportRow => $run->rows()->create([
        'number'   => 2,
        'sku'      => $sku,
        'gtin'     => '06411501111166',
        'status'   => RowStatus::Ready->value,
        'fields'   => [['to' => 'ean', 'locale' => null, 'channel' => null, 'currency' => null, 'value' => '6411501111166']],
        'problems' => [],
    ]);

    $first = $row('100-259-032');
    $second = $row('919-035-017');

    $context = new CheckContext($run, $recipe, [], []);
    app(GtinCheck::class)->check($context, collect([$first, $second]));

    expect(array_column($context->problemsOf($first), 'level', 'code'))->toBe(['gtin_repeated' => $level])
        ->and(array_column($context->problemsOf($second), 'level', 'code'))->toBe(['gtin_repeated' => $level]);
})->with([
    'shared barcode'   => [false, 'warn'],
    'unique attribute' => [true, 'hold'],
]);

it('reports a barcode another product holds, looking up only values every channel and locale share', function (): void {
    $catalog = $this->mock(Catalog::class);
    $catalog->shouldReceive('attributes')->andReturn(['ean' => (object) ['is_unique' => 0]]);
    $catalog->shouldReceive('ownersFor')->once()->with(['ean' => ['6411501111166']])
        ->andReturn(['ean' => ['6411501111166' => 'OWNER-1']]);

    $run = SmartImportRun::query()->create(['file_name' => 'supplier.xlsx', 'state' => RunState::Checking]);
    $recipe = app(RecipeFactory::class)->make(['version' => 1, 'targets' => [['from' => 'EAN', 'to' => 'ean']], 'defaults' => ['family' => 'default']]);

    $row = fn (string $sku, ?string $locale): SmartImportRow => $run->rows()->create([
        'number'   => 2,
        'sku'      => $sku,
        'status'   => RowStatus::Ready->value,
        'fields'   => [['to' => 'ean', 'locale' => $locale, 'channel' => null, 'currency' => null, 'value' => '6411501111166']],
        'problems' => [],
    ]);

    $common = $row('100-259-032', null);
    $localized = $row('919-035-017', 'en_US');

    $context = new CheckContext($run, $recipe, [], []);
    app(GtinCheck::class)->check($context, collect([$common, $localized]));

    expect(array_column($context->problemsOf($common), 'value', 'code'))->toBe(['gtin_in_catalog' => 'OWNER-1'])
        ->and($context->problemsOf($localized))->toBe([]);
});
