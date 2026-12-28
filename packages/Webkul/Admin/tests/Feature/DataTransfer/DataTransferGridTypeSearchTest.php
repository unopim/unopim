<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Admin\DataGrids\Settings\DataTransfer\ImportDataGrid;
use Webkul\Core\Models\Locale;
use Webkul\Core\Tests\Concerns\InteractsWithPlatformModules;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\DataTransfer\Models\JobTrack;

uses(DatabaseTransactions::class, InteractsWithPlatformModules::class);

beforeEach(function (): void {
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
 * @param  array<string, list<string|array<string, mixed>>>  $filters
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
 * @param  array<string, list<string|array<string, mixed>>>  $filters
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

/**
 * Create a row of the given entity type for a data transfer grid and return its id.
 *
 * A job tracker row is a track of a job of the given type (`import`, `export`).
 */
function createDataTransferGridRow(string $grid, string $entityType, string $trackType = 'export'): int
{
    $jobType = match ($grid) {
        'exports' => 'export',
        'imports' => 'import',
        default   => $trackType,
    };

    $jobInstance = ($jobType === 'import' ? JobInstances::factory()->importJob() : JobInstances::factory()->exportJob())->create([
        'code'        => 'type_search_'.$grid.'_'.$jobType.'_'.str_replace('-', '_', $entityType),
        'entity_type' => $entityType,
    ]);

    if ($grid !== 'tracker') {
        return $jobInstance->id;
    }

    return ($jobType === 'import' ? JobTrack::factory() : JobTrack::factory()->export())
        ->create(['job_instances_id' => $jobInstance->id])
        ->id;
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

dataset('type conditions', [
    'equal to a stored key'     => [['operator' => 'eq', 'value' => 'category-fields'], ['category-fields']],
    'equal to a title'          => [['operator' => 'eq', 'value' => 'Category Fields'], []],
    'in a list of stored keys'  => [['operator' => 'in_list', 'value' => ['attributes', 'attribute-groups']], ['attribute-groups', 'attributes']],
    'not in a list of keys'     => [
        ['operator' => 'not_in_list', 'value' => ['products', 'categories', 'category-fields']],
        ['attribute-families', 'attribute-groups', 'attribute-options', 'attributes'],
    ],
]);

it('filters a data transfer grid by the type column using its title, ignoring case', function (string $grid, string $jobType, string $search, array $expected): void {
    expect(dataTransferGridTypesMatching($grid, ['entity_type' => [$search]]))->toBe($expected);
})->with('data transfer grids')->with('type searches');

it('searches a data transfer grid by type title from the search box, ignoring case', function (string $grid, string $jobType, string $search, array $expected): void {
    expect(dataTransferGridTypesMatching($grid, ['all' => [$search]]))->toBe($expected);
})->with('data transfer grids')->with('type searches');

it('filters the type column of a data transfer grid with an operator against the stored key', function (string $grid, string $jobType, array $condition, array $expected): void {
    expect(dataTransferGridTypesMatching($grid, ['entity_type' => [$condition]]))->toBe($expected);
})->with('data transfer grids')->with('type conditions');

it('still searches a data transfer grid by job code from the search box', function (string $grid, string $jobType): void {
    expect(dataTransferGridTypesMatching($grid, ['all' => ['TYPE_SEARCH_'.strtoupper($jobType).'_2']]))->toBe(['category-fields']);
})->with('data transfer grids');

it('returns no data transfer grid rows for a type that does not exist', function (string $grid): void {
    expect(dataTransferGridTypesMatching($grid, ['entity_type' => ['Nonexistent Type']]))->toBe([])
        ->and(dataTransferGridTypesMatching($grid, ['all' => ['Nonexistent Type']]))->toBe([]);
})->with('data transfer grids');

it('shows the translated title in the data transfer grid type column', function (string $grid): void {
    $record = collect(fetchDataTransferGrid($grid, ['entity_type' => ['Category Fields']])['records'])
        ->firstWhere('id', $this->gridIds[$grid]['category-fields']);

    expect($record['entity_type'])->toBe('Category Fields');
})->with('data transfer grids');

it('uses a subclass job type label override when rendering the type column', function (): void {
    $grid = new class extends ImportDataGrid
    {
        public function __construct()
        {
            parent::__construct();
            $this->importers['products']['title'] = 'Custom Product Label';
        }

        public function prepareColumns(): void
        {
            $this->addJobTypeColumn('Type', 'importers');
        }
    };

    $grid->prepareColumns();
    $column = collect($grid->getColumns())->firstWhere('index', 'entity_type');

    expect(($column->closure)((object) ['entity_type' => 'products']))->toBe('Custom Product Label');
});

it('searches a data transfer grid by the type title in the locale of the admin', function (string $grid): void {
    $germanLocale = Locale::query()->where('code', 'de_DE')->first()
        ?? Locale::factory()->create(['code' => 'de_DE']);

    $this->loginAsAdmin()->update(['ui_locale_id' => $germanLocale->id]);

    expect(dataTransferGridTypesMatching($grid, ['entity_type' => ['Kategoriefelder']]))->toBe(['category-fields'])
        ->and(dataTransferGridTypesMatching($grid, ['all' => ['kategoriefelder']]))->toBe(['category-fields'])
        ->and(dataTransferGridTypesMatching($grid, ['entity_type' => ['Category Fields']]))->toBe([]);

    $record = collect(fetchDataTransferGrid($grid, ['entity_type' => ['Kategoriefelder']])['records'])
        ->firstWhere('id', $this->gridIds[$grid]['category-fields']);

    expect($record['entity_type'])->toBe('Kategoriefelder');
})->with('data transfer grids');

it('searches the job tracker by the titles of import and export job types', function (): void {
    config([
        'importers.type_search_shared'  => ['title' => 'Inbound Ledger'],
        'exporters.type_search_shared'  => ['title' => 'Outbound Ledger'],
    ]);

    $this->gridIds['tracker'] = [
        'product-associations'      => createDataTransferGridRow('tracker', 'product-associations', 'import'),
        'type_search_shared_import' => createDataTransferGridRow('tracker', 'type_search_shared', 'import'),
        'type_search_shared_export' => createDataTransferGridRow('tracker', 'type_search_shared', 'export'),
    ];

    expect(dataTransferGridTypesMatching('tracker', ['all' => ['product associations']]))->toBe(['product-associations'])
        ->and(dataTransferGridTypesMatching('tracker', ['entity_type' => ['Inbound Ledger']]))->toBe(['type_search_shared_import'])
        ->and(dataTransferGridTypesMatching('tracker', ['all' => ['outbound ledger']]))->toBe(['type_search_shared_export'])
        ->and(dataTransferGridTypesMatching('tracker', ['entity_type' => ['Ledger']]))->toBe(['type_search_shared_export', 'type_search_shared_import']);

    $records = collect(fetchDataTransferGrid('tracker', ['entity_type' => ['Ledger']])['records'])->keyBy('id');

    expect($records[$this->gridIds['tracker']['type_search_shared_import']]['entity_type'])->toBe('Inbound Ledger')
        ->and($records[$this->gridIds['tracker']['type_search_shared_export']]['entity_type'])->toBe('Outbound Ledger');
});

it('does not find a job type of a switched-off module by its title', function (string $grid): void {
    config([
        'platform_modules.records'    => ['name' => 'records', 'requires' => []],
        'importers.type_search_gated' => ['module' => 'records', 'title' => 'Gated Ledger'],
        'exporters.type_search_gated' => ['module' => 'records', 'title' => 'Gated Ledger'],
    ]);

    $this->gridIds[$grid] = ['type_search_gated' => createDataTransferGridRow($grid, 'type_search_gated')];

    $this->setPlatformModules(['pim', 'records']);

    expect(dataTransferGridTypesMatching($grid, ['entity_type' => ['Gated Ledger']]))->toBe(['type_search_gated']);

    $this->setPlatformModules('pim');

    expect(dataTransferGridTypesMatching($grid, ['entity_type' => ['Gated Ledger']]))->toBe([])
        ->and(dataTransferGridTypesMatching($grid, ['all' => ['Gated Ledger']]))->toBe([]);
})->with('data transfer grids');
