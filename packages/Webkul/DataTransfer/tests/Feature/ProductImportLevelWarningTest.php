<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackBatch;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAttribute;
use Webkul\Product\Models\VariantStructureAxis;

/**
 * Import a variant row and return its warnings.
 *
 * @param  Closure(string, string, string): array<string, ?string>  $cells
 * @return array{0: list<string>, 1: string, 2: string}
 */
function levelWarningsFor(Closure $cells, bool $clearBlanks = true): array
{
    $family = AttributeFamily::factory()->create();

    [$color, $material, $note] = array_map(
        fn (string $type): Attribute => Attribute::factory()->withOptionCodes($type === 'select' ? ['green', 'red'] : [])->create([
            'code' => 'level_'.strtolower(Str::random(8)),
            'type' => $type,
        ]),
        ['select', 'text', 'text'],
    );

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'st_'.Str::random(8),
        'name'                => 'Warnings',
        'levels'              => 2,
    ]);

    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $color->id, 'level' => 'level_1', 'position' => 0],
    ]);

    VariantStructureAttribute::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $note->id, 'level' => 'variant'],
    ]);

    $product = fn (array $attributes): Product => Product::factory()->create($attributes + ['attribute_family_id' => $family->id]);

    $parent = $product([
        'sku'                  => 'level-'.Str::random(8),
        'type'                 => 'configurable',
        'variant_structure_id' => $structure->id,
        'values'               => ['common' => [$material->code => 'wool']],
    ]);

    $group = $product([
        'sku'       => $parent->sku.'-green',
        'type'      => 'variant_group',
        'parent_id' => $parent->id,
        'values'    => ['common' => [$color->code => 'green']],
    ]);

    $simple = $product([
        'sku'       => $group->sku.'-m',
        'type'      => 'simple',
        'parent_id' => $group->id,
        'values'    => ['common' => [$note->code => 'own']],
    ]);

    $importer = resolve(Importer::class);

    $attributes = collect([$color, $material, $note]);

    foreach ([
        'typeFamilyAttributes'       => ['simple' => [$family->code => $attributes]],
        'typeFamilyAttributesByCode' => [],
        'attributeScopeCache'        => [],
        'attributeFamiliesByCode'    => [$family->code => $family],
        'channelsAndLocales'         => ['default' => ['en_US']],
        'import'                     => (new JobTrack)->setRelation('jobInstance', new JobInstances([
            'filters' => ['clear_blank_values' => $clearBlanks ? '1' : '0'],
        ])),
    ] as $property => $value) {
        (new ReflectionProperty(Importer::class, $property))->setValue($importer, $value);
    }

    $products = [];

    (new ReflectionMethod(Importer::class, 'preloadExistingProductsForImport'))->invoke($importer, [$simple->sku, $group->sku, $parent->sku]);

    $importer->prepareProducts($cells($color->code, $material->code, $note->code) + [
        'sku'              => $simple->sku,
        'type'             => 'simple',
        'parent'           => $group->sku,
        'attribute_family' => $family->code,
        'channel'          => 'default',
        'locale'           => 'en_US',
    ], $products, true);

    $warnings = array_values((new ReflectionProperty(Importer::class, 'levelWarnings'))->getValue($importer));

    return [$warnings, $color->code, $material->code];
}

it('warns when a row changes a value another level owns', function (?string $cell): void {
    [$warnings, $color] = levelWarningsFor(fn (string $color): array => [$color => $cell]);

    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]['message'])->toContain($color);
})->with(['another value' => 'red', 'blank' => null]);

it('stays quiet on a blank cell when blank clearing is off', function (): void {
    [$warnings] = levelWarningsFor(fn (string $color): array => [$color => null], clearBlanks: false);

    expect($warnings)->toBe([]);
});

it('stays quiet when a row repeats the inherited values', function (): void {
    [$warnings] = levelWarningsFor(fn (string $color, string $material): array => [$color => 'green', $material => 'wool']);

    expect($warnings)->toBe([]);
});

it('stays quiet when a row changes a value its own level owns', function (): void {
    [$warnings] = levelWarningsFor(fn (string $color, string $material, string $note): array => [$note => 'new']);

    expect($warnings)->toBe([]);
});

/**
 * Complete a job with a warning and return the report rows.
 *
 * @return list<list<string>>
 */
function completedReportRows(string $type, ?string $existingReport): array
{
    Event::fake(['data_transfer.imports.completed']);
    Storage::fake('private');
    Storage::disk('private')->makeDirectory('imports');

    $source = "sku,channel,locale,ean\nsku-1,default,en_US,0401234500000001\nsku-2,default,en_US,401234500000001\n";

    Storage::disk('private')->put('imports/source.csv', $source);

    if ($existingReport !== null) {
        Storage::disk('private')->put('imports/report.'.$type, $existingReport);
    }

    $job = JobTrack::factory()->create([
        'file_path'       => 'imports/source.csv',
        'error_file_path' => $existingReport === null ? null : 'imports/report.'.$type,
    ]);

    JobTrackBatch::factory()->create([
        'job_track_id' => $job->id,
        'state'        => Import::STATE_PROCESSED,
        'summary'      => ['created' => 0, 'updated' => 1, 'deleted' => 0, 'warnings' => [
            ['sku' => 'sku-2', 'channel' => 'default', 'locale' => 'en_US', 'message' => 'color skipped'],
        ]],
    ]);

    resolve(Import::class)->setImport($job)->setLogger(Log::channel())->completed();

    $path = Storage::disk('private')->path($job->refresh()->error_file_path);

    return array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), file($path, FILE_IGNORE_NEW_LINES));
}

it('writes warnings to the error column of a new report', function (): void {
    $rows = completedReportRows('csv', null);

    expect(end($rows[0]))->toBe('error')
        ->and(end($rows[1]))->toBe('')
        ->and(end($rows[2]))->toBe('color skipped')
        ->and($rows[2][3])->toBe('401234500000001');
});

it('adds warnings to the error column of an existing report', function (): void {
    $rows = completedReportRows('csv', "sku,channel,locale,ean,error\nsku-1,default,en_US,0401234500000001,bad ean\nsku-2,default,en_US,401234500000001,bad name\n");

    expect($rows[0])->toBe(['sku', 'channel', 'locale', 'ean', 'error'])
        ->and($rows[1])->toBe(['sku-1', 'default', 'en_US', '0401234500000001', 'bad ean'])
        ->and($rows[2])->toBe(['sku-2', 'default', 'en_US', '401234500000001', 'bad name|color skipped']);
});

it('writes warnings into an xlsx report', function (): void {
    Event::fake(['data_transfer.imports.completed']);
    Storage::fake('private');
    Storage::disk('private')->makeDirectory('imports');

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([['sku', 'ean'], ['sku-2', '401234500000001']]);
    (new Xlsx($spreadsheet))->save(Storage::disk('private')->path('imports/source.xlsx'));

    $job = JobTrack::factory()->create(['file_path' => 'imports/source.xlsx']);

    JobTrackBatch::factory()->create([
        'job_track_id' => $job->id,
        'state'        => Import::STATE_PROCESSED,
        'summary'      => ['created' => 0, 'updated' => 1, 'deleted' => 0, 'warnings' => [
            ['sku' => 'sku-2', 'channel' => 'default', 'locale' => 'en_US', 'message' => 'color skipped'],
        ]],
    ]);

    resolve(Import::class)->setImport($job)->setLogger(Log::channel())->completed();

    $path = $job->refresh()->error_file_path;

    expect($path)->toEndWith('.xlsx');

    $rows = IOFactory::load(Storage::disk('private')->path($path))->getActiveSheet()->toArray(null, false, false);

    expect($rows[0])->toBe(['sku', 'ean', 'error'])
        ->and((string) $rows[1][1])->toBe('401234500000001')
        ->and($rows[1][2])->toBe('color skipped');
});

it('matches rows whatever order the file puts its key columns in', function (): void {
    $rows = completedReportRows('csv', "channel,locale,sku,ean,error\ndefault,de_DE,sku-2,1,\ndefault,en_US,sku-2,1,\n");

    expect(array_column(array_slice($rows, 1), 4))->toBe(['', 'color skipped']);
});
