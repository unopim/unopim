<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Repositories\SmartImportRowRepository;
use Webkul\SmartImport\Services\RunChecker;
use Webkul\SmartImport\Services\StructureCreator;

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

it('keeps distinct numeric SKU strings when looking up staged parents', function (): void {
    $run = parentLookupRun();
    $skus = ['01', '1', '0'];

    foreach ($skus as $index => $sku) {
        parentLookupRow($run, $index + 2, $sku);
    }

    $parents = app(SmartImportRowRepository::class)->firstBySku($run->id, $skus);

    foreach ($skus as $sku) {
        expect($parents->get($sku)?->sku)->toBe($sku);
    }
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

it('loads the first staged parent once when assigning variant fields', function (): void {
    $run = parentLookupRun();
    $first = parentLookupRow($run, 2, 'TEE');
    parentLookupRow($run, 3, 'TEE');
    parentLookupRow($run, 4, 'TEE-BLUE', 'TEE');

    $loaded = [];
    Event::listen('eloquent.retrieved: '.SmartImportRow::class, function (SmartImportRow $row) use (&$loaded): void {
        if ($row->sku === 'TEE') {
            $loaded[] = $row->id;
        }
    });
    (new ReflectionMethod(StructureCreator::class, 'variantFields'))->invoke(app(StructureCreator::class), $run, 'default', []);

    expect($loaded)->toBe([$first->id]);
});
