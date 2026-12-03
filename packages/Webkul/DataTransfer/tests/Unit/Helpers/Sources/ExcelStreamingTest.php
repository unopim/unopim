<?php

use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Webkul\DataTransfer\Helpers\Sources\AbstractSource;
use Webkul\DataTransfer\Helpers\Sources\CSV;
use Webkul\DataTransfer\Helpers\Sources\Excel;

/**
 * Write the rows to an xlsx file on the private disk and return its path.
 */
function writeImportSheet(string $name, array $rows, ?callable $customize = null): string
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray($rows, null, 'A1', true);

    if ($customize) {
        $customize($sheet);
    }

    (new Xlsx($spreadsheet))->save(Storage::disk('private')->path($name));

    return $name;
}

/**
 * Read every data row of the source, keyed by its row number.
 */
function collectRows(AbstractSource $source): array
{
    $rows = [];

    for ($source->rewind(); $source->valid(); $source->next()) {
        $rows[$source->getCurrentRowNumber()] = $source->current();
    }

    return $rows;
}

/**
 * Rewrite one entry of an xlsx archive on the private disk.
 */
function rewriteSheetXml(string $name, callable $rewrite): void
{
    $zip = new ZipArchive;
    $zip->open(Storage::disk('private')->path($name));
    $zip->addFromString('xl/worksheets/sheet1.xml', $rewrite($zip->getFromName('xl/worksheets/sheet1.xml')));
    $zip->close();
}

afterEach(function (): void {
    Storage::disk('private')->delete([
        'stream-values.xlsx',
        'stream-blank.xlsx',
        'stream-trailing.xlsx',
        'stream-gap.xlsx',
        'stream-trailing.csv',
        'stream-wide.xlsx',
    ]);
});

it('reads xlsx values exactly as the worksheet reader did', function (): void {
    $serial = ExcelDate::PHPToExcel(new DateTimeImmutable('2026-01-15'));

    $path = writeImportSheet('stream-values.xlsx', [
        ['sku', 'price', 'released', 'label', 'active', 'empty'],
        ['SKU-1', 12.5, $serial, null, true, null],
        ['SKU-2', 7, null, 'plain', false, null],
    ], function (Worksheet $sheet): void {
        $sheet->getStyle('C2')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_YYYYMMDD);
        $sheet->setCellValue('D2', '=A2&"-x"');
    });

    $rows = collectRows(new Excel($path));

    expect(array_keys($rows))->toBe([2, 3])
        ->and($rows[2])->toBe([
            'sku'      => 'SKU-1',
            'price'    => '12.5',
            'released' => (string) $serial,
            'label'    => '=A2&"-x"',
            'active'   => '1',
            'empty'    => null,
        ])
        ->and($rows[3]['price'])->toBe('7')
        ->and($rows[3]['label'])->toBe('plain')
        ->and($rows[3]['active'])->toBe('');
});

it('stops reading at the first fully empty row', function (): void {
    $path = writeImportSheet('stream-blank.xlsx', [
        ['sku', 'name'],
        ['SKU-1', 'One'],
        [null, null],
        ['SKU-3', 'Three'],
    ]);

    expect(array_keys(collectRows(new Excel($path))))->toBe([2]);
});

it('ignores trailing rows that only repeat a stray value outside the required columns', function (): void {
    $rows = [['sku', 'name', 'media'], ['SKU-1', 'One', 'image'], ['SKU-2', 'Two', 'image']];

    for ($i = 0; $i < 1500; $i++) {
        $rows[] = [null, null, 'image'];
    }

    $source = (new Excel(writeImportSheet('stream-trailing.xlsx', $rows)))->setRequiredColumns(['sku']);

    $read = collectRows($source);

    expect(array_keys($read))->toBe([2, 3])
        ->and($source->getIgnoredTrailingRowsFrom())->toBe(4)
        ->and($source->getRequiredColumns())->toBe(['sku']);

    expect(array_keys(collectRows($source)))->toBe([2, 3]);
});

it('still returns rows missing a required value when a record follows them', function (): void {
    $source = (new Excel(writeImportSheet('stream-gap.xlsx', [
        ['sku', 'name'],
        ['SKU-1', 'One'],
        [null, 'Missing sku'],
        ['SKU-3', 'Three'],
    ])))->setRequiredColumns(['sku']);

    $read = collectRows($source);

    expect(array_keys($read))->toBe([2, 3, 4])
        ->and($read[3])->toBe(['sku' => null, 'name' => 'Missing sku'])
        ->and($read[4]['sku'])->toBe('SKU-3')
        ->and($source->getIgnoredTrailingRowsFrom())->toBeNull();
});

it('checks only the required columns present in the file', function (): void {
    $rows = [['name', 'locale', 'type', 'image'], ['One', 'de_DE', 'simple', 'image'], [null, null, null, 'image']];

    for ($i = 0; $i < 1200; $i++) {
        $rows[] = [null, null, null, 'image'];
    }

    $source = (new Excel(writeImportSheet('stream-trailing.xlsx', $rows)))
        ->setRequiredColumns(['sku', 'locale', 'type']);

    expect(array_keys(collectRows($source)))->toBe([2])
        ->and($source->getRequiredColumns())->toBe(['locale', 'type'])
        ->and($source->getIgnoredTrailingRowsFrom())->toBe(3);
});

it('reads every row when no required column is set', function (): void {
    $rows = [['sku', 'media'], ['SKU-1', 'image'], [null, 'image'], [null, 'image']];

    expect(array_keys(collectRows(new Excel(writeImportSheet('stream-trailing.xlsx', $rows)))))->toBe([2, 3, 4]);
});

it('reports progress once per row read', function (): void {
    $calls = 0;

    $source = (new Excel(writeImportSheet('stream-values.xlsx', [['sku'], ['A'], ['B'], ['C']])))
        ->setProgressCallback(function () use (&$calls): void {
            $calls++;
        });

    collectRows($source);

    expect($calls)->toBe(4);
});

it('ignores trailing csv rows with no required value', function (): void {
    Storage::disk('private')->put('stream-trailing.csv', "sku,media\nSKU-1,image\n,image\n,image\n");

    $source = (new CSV('stream-trailing.csv', ','))->setRequiredColumns(['sku']);

    expect(array_keys(collectRows($source)))->toBe([1])
        ->and($source->getIgnoredTrailingRowsFrom())->toBe(2);
});

it('reads gaps inside a streamed row as null', function (): void {
    $path = writeImportSheet('stream-values.xlsx', [['sku', 'name', 'color'], ['SKU-1', null, 'red']]);

    expect(collectRows(new Excel($path))[2])->toBe(['sku' => 'SKU-1', 'name' => null, 'color' => 'red']);
});

it('does not stream a sheet that declares more columns than excel allows', function (): void {
    $path = writeImportSheet('stream-wide.xlsx', [['sku', 'name'], ['SKU-1', 'One']]);

    rewriteSheetXml($path, fn (string $xml): string => preg_replace('/(<row r="1"[^>]*?) spans="[^"]*"/', '$1 spans="1:100000000"', $xml, 1));

    $before = memory_get_peak_usage(true);

    $rows = collectRows(new Excel($path));

    expect($rows)->toBe([2 => ['sku' => 'SKU-1', 'name' => 'One']])
        ->and(memory_get_peak_usage(true) - $before)->toBeLessThan(64 * 1024 * 1024);
});
