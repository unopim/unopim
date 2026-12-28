<?php

use Illuminate\Support\Facades\Storage;
use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRecipe;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunAnalyser;
use Webkul\SmartImport\Services\RunPresenter;
use Webkul\SmartImport\Sources\NameSource;

beforeEach(function (): void {
    $this->owner = $this->createAdminWithPermissions(permissions: ['dashboard']);

    $this->actingAs($this->owner, 'admin');
});

function matchReasonRun(int $adminId, string $csv): SmartImportRun
{
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', $csv);

    $run = SmartImportRun::query()->forceCreate(['admin_id' => $adminId, 'file_name' => 'erp.csv', 'file_path' => $path, 'state' => RunState::Uploaded]);

    app(RunAnalyser::class)->analyse($run);

    return $run->refresh();
}

it('names the reason a column was matched', function (): void {
    $names = app(NameSource::class);

    expect($names->reasons(['SKU' => ['A-1'], 'Product Title' => ['Drill'], 'Picture' => ['a.jpg']], 'default'))->toBe(['SKU' => 'name', 'Product Title' => 'synonym', 'Picture' => 'media'])
        ->and($names->reasons(['Item Code' => ['A-2']], 'default'))->toBe(['Item Code' => 'synonym'])
        ->and($names->reasons(['Final SKU' => ['A-3']], 'default'))->toBe(['Final SKU' => 'ending']);
});

it('stores match reasons on the run', function (): void {
    $run = matchReasonRun($this->owner->id, "Item Code,Product Title\nA-1,Drill\n");

    expect($run->analysis['matches'])->toBe(['Item Code' => 'synonym', 'Product Title' => 'synonym'])
        ->and($run->definition)->not->toHaveKey('reasons');
});

it('marks every column of a saved mapping as saved', function (): void {
    SmartImportRecipe::query()->forceCreate([
        'name'        => 'erp',
        'fingerprint' => (new DetectedTable('', 1, ['Code', 'Label']))->fingerprint(),
        'admin_id'    => $this->owner->id,
        'definition'  => ['version' => 1, 'targets' => [['from' => 'Code', 'to' => 'sku'], ['from' => 'Label', 'to' => 'name']], 'defaults' => ['family' => 'default']],
    ]);

    $run = matchReasonRun($this->owner->id, "Code,Label\nA-1,Drill\n");

    expect($run->analysis['source'])->toBe('saved')
        ->and($run->analysis['matches'])->toEqual(['Code' => 'saved', 'Label' => 'saved']);
});

it('keeps name reasons for columns a similar mapping never saw', function (): void {
    SmartImportRecipe::query()->forceCreate([
        'name'        => 'erp',
        'fingerprint' => 'other-file',
        'admin_id'    => $this->owner->id,
        'definition'  => ['version' => 1, 'targets' => [['from' => 'Code', 'to' => 'sku'], ['from' => 'Label', 'to' => 'name'], ['from' => 'Cost', 'to' => 'price']], 'defaults' => ['family' => 'default']],
    ]);

    $run = matchReasonRun($this->owner->id, "Code,Label,Cost,Description\nA-1,Drill,5,Strong drill\n");

    expect($run->analysis['source'])->toBe('similar')
        ->and($run->analysis['matches'])->toEqual(['Code' => 'similar', 'Label' => 'similar', 'Cost' => 'similar', 'Description' => 'name']);
});

it('flags guesses', function (string $reason, bool $guess): void {
    $run = new SmartImportRun(['analysis' => ['matches' => ['Final Name' => $reason]]]);

    expect(app(RunPresenter::class)->match($run, 'Final Name'))->toBe([
        'reason' => $reason,
        'label'  => trans('smart-import::app.matches.'.$reason),
        'guess'  => $guess,
    ]);
})->with([
    'ending'  => ['ending', true],
    'synonym' => ['synonym', false],
]);
