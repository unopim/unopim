<?php

use Webkul\Product\Enums\ProductType;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunChecker;

it('holds the variants of a held parent but not of a parent the run leaves out', function (RowStatus $parentStatus, RowStatus $expected): void {
    $run = SmartImportRun::query()->create([
        'file_name'  => 'products.csv',
        'state'      => RunState::Checking,
        'definition' => ['version' => 1, 'targets' => [], 'defaults' => ['family' => 'default'], 'options' => ['only' => 'new']],
    ]);

    $run->rows()->create([
        'number'    => 2,
        'sku'       => 'TEE',
        'type'      => ProductType::Configurable->value,
        'is_update' => true,
        'status'    => $parentStatus->value,
        'fields'    => [],
        'problems'  => [],
    ]);

    $variant = $run->rows()->create([
        'number'     => 3,
        'sku'        => 'TEE-RED',
        'parent_sku' => 'TEE',
        'status'     => RowStatus::Ready->value,
        'fields'     => [],
        'problems'   => [],
    ]);

    (fn (): mixed => $this->holdGroups($run))->call(app(RunChecker::class));

    expect(SmartImportRow::query()->find($variant->id)->status)->toBe($expected);
})->with([
    'parent left out as existing' => [RowStatus::Skipped, RowStatus::Ready],
    'parent held'                 => [RowStatus::Held, RowStatus::Held],
]);
