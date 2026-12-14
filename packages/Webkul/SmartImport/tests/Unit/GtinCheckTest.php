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
    $this->mock(Catalog::class)->shouldReceive('attributes')->andReturn(['ean' => (object) ['is_unique' => $unique ? 1 : 0]]);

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
