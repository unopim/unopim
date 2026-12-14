<?php

use Illuminate\Support\Collection;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Repositories\SmartImportRowRepository;
use Webkul\SmartImport\Services\RunChecker;

function parentLookupRun(): SmartImportRun
{
    return SmartImportRun::query()->create([
        'file_name'  => 'supplier.csv',
        'state'      => RunState::Checking,
        'definition' => ['version' => 1, 'targets' => [], 'defaults' => ['family' => 'default']],
    ]);
}

function parentLookupRow(SmartImportRun $run, int $number, string $sku, ?string $parent = null): SmartImportRow
{
    return $run->rows()->create([
        'number'     => $number,
        'sku'        => $sku,
        'parent_sku' => $parent,
        'status'     => RowStatus::Ready->value,
        'fields'     => [],
        'problems'   => [],
    ]);
}

it('loads one row for a parent sku however often the file repeats it', function (): void {
    $run = parentLookupRun();

    $first = parentLookupRow($run, 2, 'TEE');

    foreach (range(3, 40) as $number) {
        parentLookupRow($run, $number, 'TEE', 'TEE');
    }

    $hat = parentLookupRow($run, 41, 'HAT');

    $parents = app(SmartImportRowRepository::class)->firstBySku($run->id, ['TEE', 'HAT', 'TEE', null, 'GONE']);

    expect($parents)->toHaveCount(2)
        ->and($parents->get('TEE')->id)->toBe($first->id)
        ->and($parents->get('HAT')->id)->toBe($hat->id);
});

it('keeps the parent lookup of another run out', function (): void {
    $other = parentLookupRun();

    parentLookupRow($other, 2, 'TEE');

    expect(app(SmartImportRowRepository::class)->firstBySku(parentLookupRun()->id, ['TEE']))->toBeEmpty();
});

it('gives each chunk one parent row per sku', function (): void {
    $run = parentLookupRun();

    $parent = parentLookupRow($run, 2, 'TEE');

    foreach (range(3, 30) as $number) {
        parentLookupRow($run, $number, 'TEE', 'TEE');
    }

    $seen = [];

    app(RunChecker::class)->chunks($run, function (Collection $rows, CheckContext $context) use (&$seen): void {
        $seen[] = array_map(fn (SmartImportRow $row): int => $row->id, $context->parents);
    });

    expect($seen)->toBe([['TEE' => $parent->id]]);
});
