<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\DataTransfer\Models\JobTrack;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->loginAsAdmin();

    $this->gridIds = ['exports' => [], 'imports' => [], 'tracker' => []];

    foreach (['products', 'categories', 'category-fields', 'attributes', 'attribute-groups', 'attribute-families', 'attribute-options'] as $index => $entityType) {
        $exportJob = JobInstances::factory()->exportJob()->create([
            'code'        => 'type_search_export_'.$index,
            'entity_type' => $entityType,
        ]);

        $importJob = JobInstances::factory()->importJob()->create([
            'code'        => 'type_search_import_'.$index,
            'entity_type' => $entityType,
        ]);

        $this->gridIds['exports'][$entityType] = $exportJob->id;
        $this->gridIds['imports'][$entityType] = $importJob->id;
        $this->gridIds['tracker'][$entityType] = JobTrack::factory()->export()->create([
            'job_instances_id' => $exportJob->id,
        ])->id;
    }
});

/**
 * Fetch a data transfer grid with the given filters.
 *
 * @return array<string, mixed>
 */
function fetchDataTransferGrid(string $grid, array $filters): array
{
    $response = test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->json('GET', route("admin.settings.data_transfer.{$grid}.index"), [
            'locale'     => 'en_US',
            'filters'    => $filters,
            'pagination' => ['page' => 1, 'per_page' => 100],
        ]);

    $response->assertOk();

    return $response->json();
}

/**
 * Entity types of the rows created by this test that a data transfer grid returns for the given filters.
 *
 * @return list<string>
 */
function dataTransferGridTypesMatching(string $grid, array $filters): array
{
    $ids = collect(fetchDataTransferGrid($grid, $filters)['records'])->pluck('id')->all();

    return collect(test()->gridIds[$grid])
        ->filter(fn (int $id): bool => in_array($id, $ids))
        ->keys()
        ->sort()
        ->values()
        ->all();
}

dataset('data transfer grids', [
    'exports'     => ['exports', 'export'],
    'imports'     => ['imports', 'import'],
    'job tracker' => ['tracker', 'export'],
]);

dataset('type searches', [
    'products'                  => ['Products', ['products']],
    'categories'                => ['Categories', ['categories']],
    'category fields'           => ['Category Fields', ['category-fields']],
    'attributes'                => ['Attributes', ['attributes']],
    'attribute groups'          => ['Attribute Groups', ['attribute-groups']],
    'attribute families'        => ['Attribute Families', ['attribute-families']],
    'attribute options'         => ['Attribute Options', ['attribute-options']],
    'lower case title'          => ['category fields', ['category-fields']],
    'upper case title'          => ['ATTRIBUTE GROUPS', ['attribute-groups']],
    'mixed case title'          => ['aTtRiBuTe FaMiLiEs', ['attribute-families']],
    'partial title'             => ['Attribute', ['attribute-families', 'attribute-groups', 'attribute-options', 'attributes']],
    'stored key'                => ['attribute-options', ['attribute-options']],
    'title with padding spaces' => ['  Attribute Options  ', ['attribute-options']],
]);

it('filters a data transfer grid by the type column using its title, ignoring case', function (string $grid, string $jobType, string $search, array $expected) {
    expect(dataTransferGridTypesMatching($grid, ['entity_type' => [$search]]))->toBe($expected);
})->with('data transfer grids')->with('type searches');

it('searches a data transfer grid by type title from the search box, ignoring case', function (string $grid, string $jobType, string $search, array $expected) {
    expect(dataTransferGridTypesMatching($grid, ['all' => [$search]]))->toBe($expected);
})->with('data transfer grids')->with('type searches');

it('still searches a data transfer grid by job code from the search box', function (string $grid, string $jobType) {
    expect(dataTransferGridTypesMatching($grid, ['all' => ['TYPE_SEARCH_'.strtoupper($jobType).'_2']]))->toBe(['category-fields']);
})->with('data transfer grids');

it('returns no data transfer grid rows for a type that does not exist', function (string $grid) {
    expect(dataTransferGridTypesMatching($grid, ['entity_type' => ['Nonexistent Type']]))->toBe([]);
})->with('data transfer grids');

it('shows the translated title in the data transfer grid type column', function (string $grid) {
    $record = collect(fetchDataTransferGrid($grid, ['entity_type' => ['Category Fields']])['records'])
        ->firstWhere('id', $this->gridIds[$grid]['category-fields']);

    expect($record['entity_type'])->toBe('Category Fields');
})->with('data transfer grids');
