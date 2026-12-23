<?php

use Illuminate\Support\Str;
use Webkul\DataTransfer\Helpers\Error;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackBatch;
use Webkul\Product\Models\Product;

use function Pest\Laravel\assertDatabaseHas;

it('reports an invalid product status value as a row error', function (): void {
    $track = JobTrack::factory()->create(['type' => 'import', 'action' => 'append']);
    $errors = new Error;
    $importer = app(Importer::class)->setImport($track)->setErrorHelper($errors);

    expect($importer->validateRow(['sku' => 'invalid-status-product', 'status' => 'enabled'], 1))->toBeFalse()
        ->and($errors->getAllErrors()[1][0])
        ->toMatchArray(['code' => Importer::ERROR_CODE_INVALID_BOOLEAN, 'column' => 'status'])
        ->and($errors->getAllErrors()[1][0]['message'])
        ->toContain('status')->toContain('enabled');
});

it('persists the expected status for new and existing products in an import batch', function (array $statusColumn, bool $createdStatus, bool $updatedStatus): void {
    $existing = Product::factory()->simple()->create(['status' => ! $createdStatus]);
    $newSku = 'status-import-'.Str::random(8);
    $row = $statusColumn + [
        'type'             => 'simple',
        'attribute_family' => $existing->attribute_family->code,
        'channel'          => 'default',
        'locale'           => 'en_US',
    ];

    $track = JobTrack::factory()->create(['type' => 'import', 'action' => 'append']);
    $batch = JobTrackBatch::factory()->create([
        'job_track_id' => $track->id,
        'data'         => [$row + ['sku' => $newSku], $row + ['sku' => $existing->sku]],
    ]);

    expect(app(Importer::class)->setImport($track)->importBatch($batch))->toBeTrue();

    assertDatabaseHas('products', ['sku' => $newSku, 'status' => $createdStatus]);
    assertDatabaseHas('products', ['id' => $existing->id, 'status' => $updatedStatus]);
})->with([
    'true string'           => [['status' => 'true'], true, true],
    'uppercase true string' => [['status' => 'TRUE'], true, true],
    'yes string'            => [['status' => 'yes'], true, true],
    'one string'            => [['status' => '1'], true, true],
    'on string'             => [['status' => 'on'], true, true],
    'true boolean'          => [['status' => true], true, true],
    'one integer'           => [['status' => 1], true, true],
    'false string'          => [['status' => 'false'], false, false],
    'no string'             => [['status' => 'no'], false, false],
    'zero string'           => [['status' => '0'], false, false],
    'off string'            => [['status' => 'off'], false, false],
    'false boolean'         => [['status' => false], false, false],
    'zero integer'          => [['status' => 0], false, false],
    'blank cell'            => [['status' => ''], false, true],
    'null cell'             => [['status' => null], false, true],
    'missing column'        => [[], false, true],
]);
