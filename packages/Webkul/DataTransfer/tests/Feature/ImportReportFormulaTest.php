<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackBatch;

/**
 * Complete a job with a warning for the source file and return the report path.
 */
function formulaReportPath(string $source): string
{
    $job = JobTrack::factory()->create(['file_path' => $source]);

    JobTrackBatch::factory()->create([
        'job_track_id' => $job->id,
        'state'        => Import::STATE_PROCESSED,
        'summary'      => ['created' => 0, 'updated' => 1, 'deleted' => 0, 'warnings' => [
            ['sku' => 'sku-1', 'channel' => 'default', 'locale' => 'en_US', 'message' => 'color skipped'],
        ]],
    ]);

    resolve(Import::class)->setImport($job)->setLogger(Log::channel())->completed();

    return Storage::disk('private')->path($job->refresh()->error_file_path);
}

beforeEach(function (): void {
    Event::fake(['data_transfer.imports.completed']);
    Storage::fake('private');
    Storage::disk('private')->makeDirectory('imports');
});

it('escapes formulas in a csv report and leaves numbers alone', function (): void {
    Storage::disk('private')->put('imports/source.csv', "sku,=header,price,note\nsku-1,=1+1,-5,@SUM(A1)\n");

    $rows = array_map(
        fn (string $line): array => str_getcsv($line, ',', '"', ''),
        file(formulaReportPath('imports/source.csv'), FILE_IGNORE_NEW_LINES)
    );

    expect($rows[0])->toBe(['sku', "'=header'", 'price', 'note', 'error'])
        ->and($rows[1])->toBe(['sku-1', "'=1+1'", '-5', "'@SUM(A1)'", 'color skipped']);
});

it('stores formulas as text in an xlsx report', function (): void {
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray([['sku', 'note'], ['sku-1', null]]);
    $sheet->setCellValueExplicit('B2', '=1+1', DataType::TYPE_STRING);
    (new Xlsx($spreadsheet))->save(Storage::disk('private')->path('imports/source.xlsx'));

    $cell = IOFactory::load(formulaReportPath('imports/source.xlsx'))->getActiveSheet()->getCell('B2');

    expect($cell->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($cell->getValue())->toBe('=1+1')
        ->and($cell->getStyle()->getQuotePrefix())->toBeTrue();
});
