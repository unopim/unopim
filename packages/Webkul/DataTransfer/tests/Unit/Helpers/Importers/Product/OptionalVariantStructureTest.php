<?php

use Webkul\DataTransfer\Helpers\Error;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Helpers\Importers\Product\SKUStorage;
use Webkul\DataTransfer\Helpers\Sources\AbstractSource;
use Webkul\DataTransfer\Models\JobTrack;

/**
 * Exercise the real header validator without loading a catalogue or writing batches.
 * sku is registered as a valid column because it is the product identifier attribute in a real catalogue.
 */
function productHeaderImporter(array $columns): Importer
{
    $importer = Mockery::mock(Importer::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $importer->shouldReceive('initAttributes')->andReturnNull();
    $importer->shouldReceive('saveValidatedBatches')->andReturnSelf();
    $importer->setImport(new JobTrack(['id' => 1, 'action' => 'append']));
    $importer->setSource(new class($columns)
    {
        public function __construct(private array $columns) {}

        public function getColumnNames(): array
        {
            return $this->columns;
        }
    });
    $importer->setErrorHelper(new Error);

    (new ReflectionProperty(Importer::class, 'validColumnNames'))->setValue(
        $importer, array_merge(Importer::BASE_COLUMN_NAMES, ['sku'])
    );

    return $importer;
}

/**
 * Read the importer's error helper to assert on collected validation errors.
 */
function productHeaderErrors(Importer $importer): Error
{
    return (new ReflectionProperty(Importer::class, 'errorHelper'))->getValue($importer);
}

it('accepts legacy product headers with configurable_attributes and no variant_structure', function (): void {
    $importer = productHeaderImporter([
        'sku', 'locale', 'channel', 'type', 'parent', 'attribute_family', 'configurable_attributes',
    ]);

    $importer->validateData();

    expect(productHeaderErrors($importer)->getErrorsCount())->toBe(0);
});

it('accepts explicit variant_structure headers without configurable_attributes', function (): void {
    $importer = productHeaderImporter([
        'sku', 'locale', 'channel', 'type', 'parent', 'attribute_family', 'variant_structure',
    ]);

    $importer->validateData();

    expect(productHeaderErrors($importer)->getErrorsCount())->toBe(0);
});

it('still rejects a missing required product header', function (string $missing): void {
    $columns = ['sku', 'locale', 'channel', 'type', 'parent', 'attribute_family', 'variant_structure'];
    $importer = productHeaderImporter(array_values(array_diff($columns, [$missing])));

    $importer->validateData();

    expect(productHeaderErrors($importer)->getAllErrorsGroupedByCode())
        ->toHaveKey(Importer::ERROR_CODE_COLUMN_NOT_FOUND);
    expect(productHeaderErrors($importer)->getAllErrors()[''][0]['column'])->toBe($missing);
})->with(['sku', 'locale', 'channel', 'type', 'parent', 'attribute_family']);

/**
 * Build an import source that reads the given rows, keyed by column name, after a header line.
 *
 * @param  array<int, array<string, string>>  $rows
 */
function optionalVariantStructureSource(array $rows): AbstractSource
{
    return new class($rows) extends AbstractSource
    {
        private int $cursor = 0;

        /**
         * @var array<int, array<int, string>>
         */
        private array $lines;

        /**
         * Keep the rows behind a header line built from their column names.
         *
         * @param  array<int, array<string, string>>  $rows
         */
        public function __construct(array $rows)
        {
            $this->columnNames = array_keys($rows[0]);
            $this->totalColumns = count($this->columnNames);
            $this->lines = [$this->columnNames, ...array_map(array_values(...), $rows)];
        }

        /**
         * Start reading again from the header line.
         */
        public function rewind(): void
        {
            $this->cursor = 0;

            parent::rewind();
        }

        /**
         * Return the next line, or false past the last one.
         */
        protected function getNextRow(): array|bool
        {
            return $this->lines[$this->cursor++] ?? false;
        }
    };
}

/**
 * Only external catalogue reads, row validation and batch writes are replaced;
 * the production parent-row collection and inheritance logic both run.
 */
it('does not inherit variant_structure as an attribute from a parent row', function (string $type): void {
    config(['import.parallel_validation' => false]);

    $importer = Mockery::mock(Importer::class)->makePartial()->shouldAllowMockingProtectedMethods();
    foreach (['preloadCategoryCodes', 'preloadExistingProducts', 'preloadExistingUniqueValues',
        'sequentialValidateRows', 'createBatchesFromValidRows'] as $method) {
        $importer->shouldReceive($method)->once()->andReturnNull();
    }

    $importer->shouldReceive('getExistingProduct')->with('parent')->andReturnNull();

    $skuStorage = Mockery::mock(SKUStorage::class);
    $skuStorage->shouldReceive('load')->once()->with(['parent']);
    (new ReflectionProperty(Importer::class, 'skuStorage'))->setValue($importer, $skuStorage);

    $source = optionalVariantStructureSource([['sku' => 'parent', 'type' => $type, 'parent' => '', 'attribute_family' => 'default', 'variant_structure' => 'by_color', 'name' => 'Example parent']]);

    $importer->setSource($source)->setErrorHelper(new Error);
    (new ReflectionMethod(Importer::class, 'saveValidatedBatches'))->invoke($importer);

    $parents = (new ReflectionProperty(Importer::class, 'fileParentRows'))->getValue($importer);
    expect($parents['parent']['structure'])->toBe('by_color')
        ->and($parents['parent']['attributes'])->toBe(['name']);

    $inherited = (new ReflectionMethod(Importer::class, 'attributesOwnedByAncestors'))->invoke(
        $importer, ['parent' => 'parent']
    );
    expect($inherited)->toContain('name')->not->toContain('variant_structure');
})->with(['configurable', 'variant_group']);

it('rejects an explicit unknown variant structure instead of falling back to legacy axes', function (): void {
    $importer = productHeaderImporter([]);
    $importer->shouldReceive('validChannelsAndLocale')->once()->andReturnTrue();
    $importer->shouldReceive('getVariantStructure')->once()
        ->with('missing-import-test-structure', 987654)->andReturnNull();
    (new ReflectionProperty(Importer::class, 'attributeFamiliesByCode'))->setValue(
        $importer, ['example_family' => (object) ['id' => 987654]]
    );

    $valid = $importer->validateRow([
        'sku'               => 'example-parent', 'type' => 'configurable', 'attribute_family' => 'example_family',
        'variant_structure' => 'missing-import-test-structure', 'configurable_attributes' => 'color',
    ], 1);

    expect($valid)->toBeFalse()
        ->and(productHeaderErrors($importer)->getAllErrors()[1][0])
        ->toMatchArray(['code' => Importer::ERROR_VARIANT_STRUCTURE_NOT_FOUND, 'column' => 'variant_structure']);
});

it('reports an invalid product status value as a row error', function (): void {
    $importer = productHeaderImporter([]);

    expect($importer->validateRow(['sku' => 'invalid-status-product', 'status' => 'enabled'], 1))->toBeFalse()
        ->and(productHeaderErrors($importer)->getAllErrors()[1][0])
        ->toMatchArray(['code' => Importer::ERROR_CODE_INVALID_BOOLEAN, 'column' => 'status'])
        ->and(productHeaderErrors($importer)->getAllErrors()[1][0]['message'])
        ->toContain('status')->toContain('enabled');
});

it('normalizes accepted product status boolean values', function (mixed $value, int $expected): void {
    $importer = productHeaderImporter([]);

    $getProductStatus = new ReflectionMethod(Importer::class, 'getProductStatus');

    expect($getProductStatus->invoke($importer, ['status' => $value], false))->toBe($expected);
})->with([
    'true string'           => ['true', 1],
    'uppercase true string' => ['TRUE', 1],
    'yes string'            => ['yes', 1],
    'one string'            => ['1', 1],
    'false string'          => ['false', 0],
    'no string'             => ['no', 0],
    'zero string'           => ['0', 0],
]);
