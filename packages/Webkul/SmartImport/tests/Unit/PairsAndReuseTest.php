<?php

use Webkul\SmartImport\Analysis\ColumnProfiler;
use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Analysis\PairFinder;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Media\MediaLibrary;
use Webkul\SmartImport\Models\SmartImportRecipe;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\OperationRegistry;
use Webkul\SmartImport\Recipe\SourceRow;
use Webkul\SmartImport\Sources\SimilarRecipeSource;

function unpacked(array $columns, array $cells): array
{
    $rows = array_map(fn (array $values, int $index): SourceRow => new SourceRow($index + 2, array_combine($columns, $values)), $cells, array_keys($cells));
    $steps = app(PairFinder::class)->find($columns, $rows);
    $result = $rows;

    foreach ($steps as $step) {
        $result = app(OperationRegistry::class)->step($step['name'])->apply($result, $step);
    }

    return [$steps, array_map(fn (SourceRow $row): array => $row->values, iterator_to_array($result, false))];
}

it('turns option name and value columns into a column per option, carrying the name down a product', function (): void {
    [$steps, $rows] = unpacked(
        ['Handle', 'Option1 Name', 'Option1 Value', 'Option2 Name', 'Option2 Value'],
        [['tee', 'Color', 'Black', 'Size', 'S'], ['tee', '', 'Black', '', 'M'], ['tee', '', 'White', '', 'S']],
    );

    expect(array_column($steps, 'name'))->toBe(['named_pairs'])
        ->and(array_column($rows, 'Color'))->toBe(['Black', 'Black', 'White'])
        ->and(array_column($rows, 'Size'))->toBe(['S', 'M', 'S']);
});

it('pairs attribute name columns with value columns spelled value(s)', function (): void {
    [, $rows] = unpacked(['SKU', 'Attribute 1 name', 'Attribute 1 value(s)'], [['H-S', 'Size', 'S'], ['H-M', 'Size', 'M']]);

    expect(array_column($rows, 'Size'))->toBe(['S', 'M']);
});

it('never pairs a plain name column with a plain value column', function (): void {
    [$steps] = unpacked(['Name', 'Value'], [['Shirt', '10'], ['Hat', '12']]);

    expect($steps)->toBe([]);
});

it('splits packed cells with the separators that give the most attributes', function (string $cell, array $expected): void {
    [, $rows] = unpacked(['sku', 'extra'], [['A', $cell], ['B', $cell]]);

    expect(array_intersect_key($rows[0], $expected))->toBe($expected);
})->with([
    'key=value list'       => ['color=Red,material=Nylon,strap_length=120 cm', ['color' => 'Red', 'material' => 'Nylon', 'strap_length' => '120 cm']],
    'flags after a value'  => ['Shape~Robusto~~False|Ring~50~~False', ['Shape' => 'Robusto', 'Ring' => '50']],
    'label: value list'    => ['Fit: Slim; Fabric: Cotton', ['Fit' => 'Slim', 'Fabric' => 'Cotton']],
]);

it('leaves lists of links, codes and times alone', function (string $cell): void {
    [$steps] = unpacked(['sku', 'extra'], [['A', $cell], ['B', $cell]]);

    expect($steps)->toBe([]);
})->with([
    'links'        => ['https://cdn.example.test/a.jpg; https://cdn.example.test/b.jpg'],
    'related skus' => ['ABC-NEW-04-Red~1~~|XYZ-CHA-05-Blu~2~~'],
    'times'        => ['10:30|11:45'],
]);

it('names an unpacked column after its source when the file already has a column of that name', function (): void {
    [$steps, $rows] = unpacked(['SKU', 'RING', 'AttributeList'], [['A', '50', 'Ring~50~~False|Shape~Toro~~False']]);

    expect($steps[0]['names'])->toBe(['Ring' => 'AttributeList › Ring', 'Shape' => 'Shape'])
        ->and($rows[0]['AttributeList › Ring'])->toBe('50');
});

it('matches the columns a remembered mapping never saw by their names', function (): void {
    SmartImportRecipe::query()->forceCreate([
        'admin_id'    => $this->loginAsAdmin()->id,
        'name'        => 'Supplier feed',
        'fingerprint' => 'other-file',
        'definition'  => ['version' => 1, 'targets' => [['from' => 'SKU', 'to' => 'sku'], ['from' => 'Name', 'to' => 'name'], ['from' => 'Images', 'to' => 'image']], 'defaults' => ['family' => 'default']],
    ]);

    $columns = ['SKU', 'Name', 'Images', 'Description'];
    $profiles = (new ColumnProfiler)->profile($columns, [new SourceRow(2, ['SKU' => 'A', 'Name' => 'Shirt', 'Images' => 'a.jpg', 'Description' => 'Soft cotton shirt'])]);

    $definition = app(SimilarRecipeSource::class)->propose(new DetectedTable('csv', 1, $columns), $profiles);

    expect(array_column($definition['targets'], 'to', 'from'))->toMatchArray(['SKU' => 'sku', 'Name' => 'name', 'Description' => 'description']);
});

it('reads every image of a cell that lists several files of the upload', function (): void {
    $run = SmartImportRun::query()->create(['file_name' => 'feed.zip', 'state' => RunState::Checking]);
    $library = app(MediaLibrary::class);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

    $library->add($run, 'img/front.png', $png);
    $library->add($run, 'img/back.png', $png."\0");

    expect($library->references($run, 'img/front.png|img/back.png'))->toBe(['img/front.png', 'img/back.png']);
});

it('joins numbered category level columns into one path, skipping empty levels', function (): void {
    [$steps, $rows] = unpacked(
        ['SKU', 'Category Level 1', 'Category Level 2', 'Category Level 3', 'Supplier Category 1'],
        [['A', 'Κλειδαριές', 'Λουκέτα', 'Μπρούτζινα', 'Locks'], ['B', 'Κήπος', '', 'Ψαλίδια', '']],
    );

    expect(array_column($steps, 'into'))->toBe(['Category path'])
        ->and(array_column($rows, 'Category path'))->toBe(['Κλειδαριές > Λουκέτα > Μπρούτζινα', 'Κήπος > Ψαλίδια']);
});

it('leaves numbered columns that each hold a whole category path apart', function (): void {
    [$steps] = unpacked(
        ['SKU', 'Supplier Category 1', 'Supplier Category 2'],
        [['A', 'DIY @ Sealants @ Hybrid', 'HARDWARE @ Sealants @ Polymers'], ['B', 'Garden @ Tools', 'Home @ Tools']],
    );

    expect(array_column($steps, 'into'))->not->toContain('Supplier Category path');
});
