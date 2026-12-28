<?php

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Webkul\SmartImport\Analysis\TableDetector;
use Webkul\SmartImport\Analysis\TableRows;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use Webkul\SmartImport\Readers\CellFormats;
use Webkul\SmartImport\Readers\ReaderFactory;
use Webkul\SmartImport\Readers\WorkbookGuard;
use Webkul\SmartImport\Readers\XlsReader;
use Webkul\SmartImport\Readers\XlsxReader;
use Webkul\SmartImport\Recipe\SourceRow;

function smartImportTable(string $path): array
{
    $reader = resolve(ReaderFactory::class)->make($path);
    $table = resolve(TableDetector::class)->detect($reader);

    return [$table, iterator_to_array(resolve(TableRows::class)->stream($reader, $table), false)];
}

function smartImportValues(string $path): array
{
    return array_map(fn (SourceRow $row): array => $row->values, smartImportTable($path)[1]);
}

/**
 * The Ods writer drops date formats, so write date cells the way LibreOffice saves them.
 */
function smartImportOdsDates(string $path): void
{
    $zip = new ZipArchive;
    $zip->open($path);

    $content = preg_replace(
        '/office:value-type="float" office:value="46000"/',
        'office:value-type="date" office:date-value="2025-12-09"',
        (string) $zip->getFromName('content.xml'),
    );

    $zip->addFromString('content.xml', (string) $content);
    $zip->close();
}

beforeEach(function (): void {
    $this->directory = sys_get_temp_dir().'/smart-import-'.uniqid();

    mkdir($this->directory);

    $this->csv = function (string $content): string {
        file_put_contents($path = $this->directory.'/file.csv', $content);

        return $path;
    };

    $this->workbook = function (string $type, Closure $fill): string {
        $fill($workbook = new Spreadsheet);

        IOFactory::createWriter($workbook, $type)->save($path = $this->directory.'/file.'.strtolower($type));

        if ($type === 'Ods') {
            smartImportOdsDates($path);
        }

        return $path;
    };
});

afterEach(function (): void {
    array_map(unlink(...), glob($this->directory.'/*'));

    rmdir($this->directory);
});

it('reads csv files whatever their encoding, delimiter or line endings', function (string $content): void {
    expect(smartImportValues(($this->csv)($content)))->toBe([['sku' => 'A1', 'name' => 'Größe']]);
})->with([
    'utf-8'         => ["sku;name\nA1;Größe\n"],
    'utf-8 bom'     => ["\xEF\xBB\xBFsku;name\nA1;Größe\n"],
    'utf-16 le'     => ["\xFF\xFE".mb_convert_encoding("sku;name\nA1;Größe\n", 'UTF-16LE', 'UTF-8')],
    'utf-16 be'     => ["\xFE\xFF".mb_convert_encoding("sku;name\nA1;Größe\n", 'UTF-16BE', 'UTF-8')],
    'windows-1252'  => [mb_convert_encoding("sku;name\nA1;Größe\n", 'Windows-1252', 'UTF-8')],
    'comma'         => ["sku,name\nA1,Größe\n"],
    'tab'           => ["sku\tname\nA1\tGröße\n"],
    'pipe'          => ["sku|name\nA1|Größe\n"],
    'sep line'      => ["sep=;\nsku;name\nA1;Größe\n"],
    'cr endings'    => ["sku;name\rA1;Größe\r"],
    'crlf endings'  => ["sku;name\r\nA1;Größe\r\n"],
    'title on top'  => ["ACME price list\n\nsku;name\nA1;Größe\n"],
    'header spaces' => [" sku ; name \nA1;Größe\n"],
]);

it('is not misled by decimal commas when choosing the delimiter', function (): void {
    expect(smartImportValues(($this->csv)("sku;price;cost\nA1;12,50;1,2\nA2;3,00;1,1\n")))
        ->toBe([
            ['sku' => 'A1', 'price' => '12,50', 'cost' => '1,2'],
            ['sku' => 'A2', 'price' => '3,00', 'cost' => '1,1'],
        ]);
});

it('keeps reading after a blank row and keeps the original row numbers', function (string $type): void {
    $path = $type === 'Csv'
        ? ($this->csv)("sku;name\nA1;Shirt\n\nA2;Hat\n")
        : ($this->workbook)($type, fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt'], [null, null], ['A2', 'Hat']]));

    [, $rows] = smartImportTable($path);

    expect(array_map(fn (SourceRow $row): array => [$row->number, $row->values['sku']], $rows))->toBe([[2, 'A1'], [4, 'A2']]);
})->with(['Csv', 'Xlsx', 'Xls']);

it('keeps every column when headers repeat', function (): void {
    expect(smartImportValues(($this->csv)("sku;image;image\nA1;one.jpg;two.jpg\n")))
        ->toBe([['sku' => 'A1', 'image' => 'one.jpg', 'image (2)' => 'two.jpg']]);
});

it('pads short rows and flags values beyond the last column', function (): void {
    [, $rows] = smartImportTable(($this->csv)("sku;name\nA1\nA2;Hat;oops\nA3;Sock\n"));

    expect($rows[0]->values)->toBe(['sku' => 'A1', 'name' => null])
        ->and($rows[0]->problems)->toBe([])
        ->and($rows[1]->problems)->toBe([['code' => 'extra_cells', 'column' => null]]);
});

it('reads dates, formulas and long numbers as the user sees them', function (string $type): void {
    $path = ($this->workbook)($type, function (Spreadsheet $book): void {
        $sheet = $book->getActiveSheet();
        $sheet->fromArray(['sku', 'ean', 'long', 'date', 'total', 'error']);
        $sheet->setCellValue('A2', 'A1');
        $sheet->setCellValueExplicit('B2', 8712345678901, DataType::TYPE_NUMERIC);
        $sheet->setCellValueExplicit('C2', 12345678901234567, DataType::TYPE_NUMERIC);
        $sheet->setCellValue('D2', 46000);
        $sheet->getStyle('D2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $sheet->setCellValue('E2', '=10*1.21');
        $sheet->setCellValueExplicit('F2', '#N/A', DataType::TYPE_ERROR);
    });

    [, [$row]] = smartImportTable($path);

    expect($row->values)->toMatchArray(['ean' => '8712345678901', 'date' => '2025-12-09', 'total' => '12.1', 'error' => null])
        ->and($row->problems)->toBe([
            ['code' => 'lost_digits', 'column' => 'long'],
            ['code' => 'cell_error', 'column' => 'error'],
        ]);
})->with(['Xlsx', 'Xls', 'Ods']);

it('repeats vertically merged values on every row they cover', function (string $type): void {
    $path = ($this->workbook)($type, function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['style', 'size'], ['Shirt', 'S'], [null, 'M'], [null, 'L'], ['Hat', 'S']]);
        $book->getActiveSheet()->mergeCells('A2:A4');
    });

    expect(array_column(smartImportValues($path), 'style'))->toBe(['Shirt', 'Shirt', 'Shirt', 'Hat']);
})->with(['Xlsx', 'Xls', 'Ods']);

it('finds the table behind a cover sheet', function (string $type): void {
    $path = ($this->workbook)($type, function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['Read me'], ['Contact us']]);
        $book->createSheet()->setTitle('Data')->fromArray([['sku', 'name'], ['A1', 'Shirt']]);
    });

    expect(smartImportTable($path)[0]->sheet)->toBe('Data');
})->with(['Xlsx', 'Xls', 'Ods']);

it('refuses files it cannot read', function (string $name, string $content): void {
    file_put_contents($path = $this->directory.'/'.$name, $content);

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class);
})->with([
    'not a workbook'    => ['fake.xlsx', 'hello'],
    'not an old one'    => ['fake.xls', 'hello'],
    'empty'             => ['empty.csv', ''],
    'header only'       => ['header.csv', "sku;name\n"],
    'unknown extension' => ['file.pdf', '%PDF'],
]);

it('gives the same fingerprint to files with the same columns', function (): void {
    [$first] = smartImportTable(($this->csv)("sku;name\nA1;Shirt\n"));
    [$second] = smartImportTable(($this->csv)("Name,SKU\nHat,A2\n"));
    [$third] = smartImportTable(($this->csv)("sku;title\nA1;Shirt\n"));

    expect($second->fingerprint())->toBe($first->fingerprint())
        ->and($third->fingerprint())->not->toBe($first->fingerprint());
});

it('reads Cyrillic and Japanese files saved before utf-8', function (string $encoding, string $name): void {
    $content = mb_convert_encoding("sku;name\nA1;{$name}\nA2;{$name}\n", $encoding, 'UTF-8');

    expect(array_column(smartImportValues(($this->csv)($content)), 'name'))->toBe([$name, $name]);
})->with([
    'cyrillic' => ['Windows-1251', 'Хлопковая рубашка'],
    'japanese' => ['SJIS-win', '綿のシャツ'],
    'greek'    => ['ISO-8859-7', 'Ψαλίδι γενικής χρήσης'],
]);

it('reads Greek saved by Windows, whose code page mbstring lacks', function (): void {
    $content = "sku;name\nA1;\xD8\xC1\xCB\xC9\xC4\xC9 \xC3\xC5\xCD\xC9\xCA\xC7\xD3 \x96 21CM\nA2;\xD4\xE5\xec\xdc\xf7\xe9\xef\n";

    expect(array_column(smartImportValues(($this->csv)($content)), 'name'))->toBe(['ΨΑΛΙΔΙ ΓΕΝΙΚΗΣ – 21CM', 'Τεμάχιο']);
})->skip(fn (): bool => ! function_exists('iconv'), 'needs iconv');

it('refuses text whose characters it cannot tell', function (): void {
    smartImportTable(($this->csv)("sku;name\nA1;Pi\xB3ka no\xBFna\n"));
})->throws(UnreadableFileException::class);

it('reads a workbook saved under a csv name', function (): void {
    $path = ($this->workbook)('Xlsx', fn (Spreadsheet $workbook): Worksheet => $workbook->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    rename($path, $this->directory.'/file.csv');

    expect(smartImportValues($this->directory.'/file.csv'))->toBe([['sku' => 'A1', 'name' => 'Shirt']]);
});

it('keeps the leading zeros and percentages a workbook shows', function (): void {
    $path = ($this->workbook)('Xlsx', function (Spreadsheet $workbook): void {
        $sheet = $workbook->getActiveSheet()->fromArray([['sku', 'recycled'], [123, 0.5]]);

        $sheet->getStyle('A2')->getNumberFormat()->setFormatCode('00000');
        $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('0%');
    });

    expect(smartImportValues($path))->toBe([['sku' => '00123', 'recycled' => '50']]);
});

it('ignores a leading zero format longer than a number may be padded to', function (): void {
    $path = ($this->workbook)('Xlsx', function (Spreadsheet $workbook): void {
        $sheet = $workbook->getActiveSheet()->fromArray([['sku'], [123]]);

        $sheet->getStyle('A2')->getNumberFormat()->setFormatCode(str_repeat('0', 5000));
    });

    expect(smartImportValues($path))->toBe([['sku' => '123']]);
});

it('tells numbers a workbook stored as numbers from numbers typed as text', function (string $type): void {
    $path = ($this->workbook)($type, function (Spreadsheet $workbook): void {
        $sheet = $workbook->getActiveSheet()->fromArray([['sku', 'cost', 'typed', 'date']]);

        $sheet->setCellValue('A2', 'A1');
        $sheet->setCellValue('B2', 23.306);
        $sheet->setCellValueExplicit('C2', '23.306', DataType::TYPE_STRING);
        $sheet->setCellValue('D2', 46000);
        $sheet->getStyle('D2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    });

    [, [$row]] = smartImportTable($path);

    expect($row->values)->toMatchArray(['cost' => '23.306', 'typed' => '23.306'])
        ->and($row->numbers)->toBe(['cost' => true]);
})->with(['Xlsx', 'Xls', 'Ods']);

it('finds the header when some columns have no name', function (): void {
    [$table] = smartImportTable(($this->csv)("sku,,name,\nA1,x,Shirt 1,y\nA2,x,Shirt 2,y\nA3,x,Shirt 3,y\n"));

    expect($table->headerRow)->toBe(1);
});

it('refuses an old workbook wider than the mapping can take before loading it', function (string $type): void {
    config(['smart_import.limits.columns' => 3]);

    $path = ($this->workbook)($type, fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name', 'price', 'cost'], ['A1', 'Shirt', '9', '5']]));

    smartImportTable($path);
})->with(['Xls', 'Ods'])->throws(UnreadableFileException::class);

it('refuses a workbook held in memory whose rows times columns exceed the cell budget, though neither does alone', function (string $type): void {
    config(['smart_import.limits.memory_cells' => 7]);

    $path = ($this->workbook)($type, fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name', 'price', 'cost'], ['A1', 'Shirt', '9', '5']]));

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
})->with(['Xls', 'Ods']);

it('measures an OpenDocument sheet before the library inflates it', function (): void {
    $path = ($this->workbook)('Ods', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('content.xml', str_replace('</office:body>', str_repeat('<text:p/>', 5000).'</office:body>', (string) $zip->getFromName('content.xml')));
    $zip->close();

    config(['smart_import.limits.memory_cells' => 500]);

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('refuses a text file wider than the mapping can take', function (): void {
    config(['smart_import.limits.columns' => 3]);

    smartImportTable(($this->csv)("sku;name;price;cost\nA1;Shirt;9;5\n"));
})->throws(UnreadableFileException::class);

it('refuses a row longer than a reader may hold, as an unclosed quote makes', function (string $content): void {
    config(['smart_import.limits.record_kilobytes' => 1]);

    expect(fn (): array => smartImportTable(($this->csv)($content)))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-long-row'));
})->with([
    'one line without an end' => ["sku;name\nA1;".str_repeat(';', 5000)."\n"],
    'a quote never closed'    => ["sku;name\nA1;\"Shirt\n".str_repeat("A2;Hat\n", 400)],
]);

it('stops walking a streamed workbook once it has read its budget of cells', function (): void {
    config(['smart_import.limits.stream_cells' => 5]);

    $path = ($this->workbook)('Xlsx', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt'], ['A2', 'Hat'], ['A3', 'Sock']]));

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('counts the empty rows a streamed workbook declares against its budget', function (): void {
    config(['smart_import.limits.stream_cells' => 50]);

    $path = ($this->workbook)('Xlsx', function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]);
        $book->getActiveSheet()->setCellValue('A500', 'A2');
    });

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('ends a merged range on its last row and starts the next one below it', function (): void {
    $path = ($this->workbook)('Xlsx', function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['style', 'size'], ['Shirt', 'S'], [null, 'M'], ['Hat', 'S'], [null, 'M'], [null, 'S']]);
        $book->getActiveSheet()->mergeCells('A2:A3');
        $book->getActiveSheet()->mergeCells('A4:A5');
    });

    expect(array_column(smartImportValues($path), 'style'))->toBe(['Shirt', 'Shirt', 'Hat', 'Hat', null]);
});

it('refuses a streamed workbook declaring more rows than a workbook can hold', function (): void {
    config(['smart_import.limits.stream_rows' => 3]);

    $path = ($this->workbook)('Xlsx', function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]);
        $book->getActiveSheet()->setCellValue('A500', 'A2');
    });

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-many-rows', ['max' => 3]));
});

it('refuses a streamed workbook with more merged ranges than a reader may keep', function (): void {
    config(['smart_import.limits.merged_ranges' => 2]);

    $path = ($this->workbook)('Xlsx', function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['style', 'size'], ['Shirt', 'S'], [null, 'M'], ['Hat', 'S'], [null, 'M'], ['Sock', 'S'], [null, 'M']]);

        array_map($book->getActiveSheet()->mergeCells(...), ['A2:A3', 'A4:A5', 'A6:A7']);
    });

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('counts the style records of an old workbook before the library keeps an object for each', function (): void {
    config(['smart_import.limits.xls_styles' => 60]);

    $path = ($this->workbook)('Xls', function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]);

        foreach (range(1, 80) as $row) {
            $book->getActiveSheet()->getStyle("D{$row}")->getFont()->setSize(8 + $row);
        }
    });

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('counts the cells of an OpenDocument sheet as the library makes them, whatever the file calls them', function (): void {
    $path = ($this->workbook)('Ods', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $rows = '<t:table-row xmlns:t="urn:oasis:names:tc:opendocument:xmlns:table:1.0" t:number-rows-repeated="1000">'
        .'<t:table-cell office:value-type="string" t:number-columns-repeated="1000"><text:p>x</text:p></t:table-cell></t:table-row>';

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('content.xml', str_replace('</table:table>', $rows.'</table:table>', (string) $zip->getFromName('content.xml')));
    $zip->close();

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('measures the part that tells an OpenDocument file apart before the library inflates it', function (): void {
    config(['smart_import.limits.xml_tags' => 2000]);

    $path = ($this->workbook)('Ods', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('META-INF/manifest.xml', str_replace('</manifest:manifest>', str_repeat('<manifest:file-entry/>', 5000).'</manifest:manifest>', (string) $zip->getFromName('META-INF/manifest.xml')));
    $zip->close();

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('counts the attributes of a workbook part against what a parser may build', function (): void {
    config(['smart_import.limits.xml_tags' => 2000]);

    $path = ($this->workbook)('Xlsx', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('xl/workbook.xml', str_replace('<workbook ', '<workbook '.implode(' ', array_map(fn (int $i): string => "a{$i}=\"\"", range(1, 5000))).' ', (string) $zip->getFromName('xl/workbook.xml')));
    $zip->close();

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class);
});

it('charges every element of an OpenDocument sheet to what a parser may build, cell or not', function (): void {
    config(['smart_import.limits.xml_tags' => 2000]);

    $path = ($this->workbook)('Ods', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('content.xml', str_replace('</office:spreadsheet>', str_repeat('<x a=""/>', 5000).'</office:spreadsheet>', (string) $zip->getFromName('content.xml')));
    $zip->close();

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('refuses a workbook listing more sheets than a reader may open', function (string $type): void {
    config(['smart_import.limits.sheets' => 2]);

    $path = ($this->workbook)($type, function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]);
        $book->createSheet()->setTitle('Two');
        $book->createSheet()->setTitle('Three');
    });

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
})->with(['Xlsx', 'Xls', 'Ods']);

it('charges every read of a streamed workbook to the one budget of the file', function (): void {
    config(['smart_import.limits.stream_cells' => 12]);

    $reader = resolve(ReaderFactory::class)->make(($this->workbook)('Xlsx', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt'], ['A2', 'Hat'], ['A3', 'Sock']])));

    expect(iterator_to_array($reader->rows('Worksheet'), false))->toHaveCount(4)
        ->and(fn (): array => iterator_to_array($reader->rows('Worksheet'), false))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('reads a streamed workbook again within its budget', function (): void {
    $reader = resolve(ReaderFactory::class)->make(($this->workbook)('Xlsx', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']])));

    expect(iterator_to_array($reader->rows('Worksheet'), false))->toHaveCount(2)
        ->and(iterator_to_array($reader->rows('Worksheet'), false))->toHaveCount(2)
        ->and($reader->sheets())->toBe(['Worksheet']);
});

it('refuses a streamed workbook that inflates to more than a reader may go through, whatever its parts hold', function (): void {
    $path = ($this->workbook)('Xlsx', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('xl/media/padding.bin', str_repeat('a', 3 * 1024 * 1024));
    $zip->close();

    config(['smart_import.limits.workbook_kilobytes' => 2048]);

    expect(filesize($path))->toBeLessThan(100 * 1024)
        ->and(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('refuses a streamed workbook whose sheets share one part', function (): void {
    $path = ($this->workbook)('Xlsx', function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]);
        $book->createSheet()->setTitle('Two')->fromArray([['sku', 'name'], ['A2', 'Hat']]);
    });

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('xl/_rels/workbook.xml.rels', str_replace('worksheets/sheet2.xml', '/xl/worksheets/sheet1.xml', (string) $zip->getFromName('xl/_rels/workbook.xml.rels')));
    $zip->close();

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('still reads a streamed workbook whose archive lists its folders', function (): void {
    $path = ($this->workbook)('Xlsx', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addEmptyDir('xl/media');
    $zip->close();

    expect(smartImportValues($path))->toBe([['sku' => 'A1', 'name' => 'Shirt']]);
});

it('measures an old workbook by the rows its settings reach, not only by its cells', function (): void {
    config(['smart_import.limits.xls_rows' => 500]);

    $path = ($this->workbook)('Xls', function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]);
        $book->getActiveSheet()->getRowDimension(900)->setRowHeight(30);
    });

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('counts the cells an old workbook packs into one record', function (int $code, string $record, int $cells): void {
    $reader = new class extends XlsReader
    {
        public function cost(int $code, string $record): int
        {
            return $this->cellsOf($code, strlen($record), substr($record, 0, 4).substr($record, -2));
        }
    };

    expect($reader->cost($code, $record))->toBe($cells);
})->with([
    'a run of numbers'               => [Xls::XLS_TYPE_MULRK, pack('vv', 0, 0).str_repeat("\0", 18).pack('v', 2), 3],
    'a run naming more than it has'  => [Xls::XLS_TYPE_MULRK, pack('vv', 0, 0).str_repeat("\0", 6).pack('v', 999), 1000],
    'a run of empty cells'           => [Xls::XLS_TYPE_MULBLANK, pack('vv', 0, 0).str_repeat("\0", 10).pack('v', 4), 5],
    'a run of columns'               => [Xls::XLS_TYPE_COLINFO, pack('vv', 0, 9).str_repeat("\0", 8), 10],
    'a list of merged ranges'        => [Xls::XLS_TYPE_MERGEDCELLS, pack('v', 3).str_repeat("\0", 24), 3],
    'a single cell'                  => [Xls::XLS_TYPE_NUMBER, str_repeat("\0", 14), 1],
]);

it('counts the columns an OpenDocument sheet declares, which the library keeps one by one', function (): void {
    $path = ($this->workbook)('Ods', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('content.xml', (string) preg_replace('~(<table:table [^>]*>)~', '$1<table:table-column table:number-columns-repeated="16000"/>', (string) $zip->getFromName('content.xml'), 1));
    $zip->close();

    config(['smart_import.limits.memory_cells' => 5000]);

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.too-much-data'));
});

it('measures a workbook once however often its slices open it', function (): void {
    $path = ($this->workbook)('Xlsx', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $guard = Mockery::mock(WorkbookGuard::class)->makePartial();
    $guard->shouldReceive('fits')->once()->andReturnTrue();

    app()->instance(WorkbookGuard::class, $guard);

    resolve(XlsxReader::class)->open($path);
    resolve(XlsxReader::class)->open($path);
});

it('reads the styles and sheet list of a workbook once for all its sheets', function (): void {
    $path = ($this->workbook)('Xlsx', function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['sku'], ['007']]);
        $book->getActiveSheet()->getStyle('A2')->getNumberFormat()->setFormatCode('000');
        $book->createSheet()->setTitle('Second')->fromArray([['sku'], ['008']]);
    });

    $formats = new class extends CellFormats
    {
        public int $reads = 0;

        protected function parts(string $path): array
        {
            $this->reads++;

            return parent::parts($path);
        }
    };

    iterator_to_array($formats->rows($path, 'Worksheet'));
    iterator_to_array($formats->rows($path, 'Second'));

    expect($formats->reads)->toBe(1);
});

it('refuses a workbook keeping a sheet outside xl/worksheets, where the geometry scan never looks', function (string $part, string $target): void {
    $path = ($this->workbook)('Xlsx', fn (Spreadsheet $book): Worksheet => $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]));

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->renameName('xl/worksheets/sheet1.xml', $part);
    $zip->addFromString('xl/_rels/workbook.xml.rels', str_replace('worksheets/sheet1.xml', $target, (string) $zip->getFromName('xl/_rels/workbook.xml.rels')));
    $zip->close();

    expect(fn (): array => smartImportTable($path))->toThrow(UnreadableFileException::class);
})->with([
    'beside the worksheets' => ['xl/custom/s.xml', 'custom/s.xml'],
    'below the worksheets'  => ['xl/worksheets/sub/s.xml', 'worksheets/sub/s.xml'],
]);

it('skips a merged range that is not a range', function (): void {
    $path = ($this->workbook)('Xlsx', function (Spreadsheet $book): void {
        $book->getActiveSheet()->fromArray([['style', 'size'], ['Shirt', 'S'], [null, 'M']]);
        $book->getActiveSheet()->mergeCells('A2:A3');
    });

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('ref="A2:A3"', 'ref="@@:B3"', (string) $zip->getFromName('xl/worksheets/sheet1.xml')));
    $zip->close();

    expect(array_column(smartImportValues($path), 'style'))->toBe(['Shirt', null]);
});

it('keeps the leading zeros and percentages of an old workbook', function (): void {
    $path = ($this->workbook)('Xls', function (Spreadsheet $workbook): void {
        $sheet = $workbook->getActiveSheet()->fromArray([['sku', 'recycled'], [123, 0.5]]);

        $sheet->getStyle('A2')->getNumberFormat()->setFormatCode('00000');
        $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('0%');
    });

    expect(smartImportValues($path))->toBe([['sku' => '00123', 'recycled' => '50']]);
});

it('tells which number formats change what a number means', function (string $code, ?string $rule): void {
    expect(CellFormats::rule($code))->toBe($rule);
})->with([
    'zeros'       => ['00000', '00000'],
    'one zero'    => ['0', null],
    'too many'    => [str_repeat('0', 5000), null],
    'percent'     => ['0.00%', CellFormats::PERCENT],
    'general'     => ['General', null],
]);
