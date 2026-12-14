<?php

use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Models\Product;
use Webkul\Product\Type\AbstractType;
use Webkul\SmartImport\Checks\AssociationCheck;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use Webkul\SmartImport\Media\Archive;
use Webkul\SmartImport\Media\MediaCollector;
use Webkul\SmartImport\Media\MediaLibrary;
use Webkul\SmartImport\Media\SheetPictures;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\RecipeFactory;

/**
 * Store an archive as an upload, after rewriting the size its directory states for the entries of a name.
 */
function smartImportArchive(array $entries, ?string $understate = null, int $stated = 0): array
{
    $path = 'smart-imports/'.uniqid().'.zip';

    Storage::disk('private')->makeDirectory('smart-imports');

    $file = Storage::disk('private')->path($path);

    $zip = new ZipArchive;
    $zip->open($file, ZipArchive::CREATE);

    foreach ($entries as $name => $contents) {
        $zip->addFromString($name, $contents);
    }

    $zip->close();

    if ($understate !== null) {
        $bytes = (string) file_get_contents($file);

        for ($at = strpos($bytes, "PK\x01\x02"); $at !== false; $at = strpos($bytes, "PK\x01\x02", $at + 46)) {
            if (str_starts_with(substr($bytes, $at + 46), $understate)) {
                $bytes = substr_replace($bytes, pack('V', $stated), $at + 24, 4);
            }
        }

        file_put_contents($file, $bytes);
    }

    return [SmartImportRun::query()->create(['file_name' => 'feed.zip', 'file_path' => $path, 'state' => RunState::Analysing]), $path];
}

it('refuses an archive entry that states no size for the data it holds', function (): void {
    [$run, $path] = smartImportArchive(['products.csv' => "sku;name\nA1;Shirt\n", 'front.png' => str_repeat('a', 20000)], 'front.png');

    expect(function () use ($run, $path): void {
        app(Archive::class)->unpack($run, $path);
    })->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.unsafe-archive'));
});

it('refuses an archive whose entry inflates to another size than it states', function (): void {
    [$run, $path] = smartImportArchive(['products.csv' => "sku;name\nA1;Shirt\n", 'front.png' => str_repeat('a', 20000)], 'front.png', 10);

    expect(function () use ($run, $path): void {
        app(Archive::class)->unpack($run, $path);
    })->toThrow(UnreadableFileException::class, trans('smart-import::app.errors.unsafe-archive'));
});

it('still unpacks an archive whose entries are what they state', function (): void {
    [$run, $path] = smartImportArchive(['products.csv' => "sku;name\nA1;Shirt\n", 'empty.csv' => '', 'notes.txt' => base64_encode(random_bytes(1500))]);

    app(Archive::class)->unpack($run, $path);

    expect($run->fresh()->file_name)->toBe('notes.txt');
});

it('reads a drawing once, however often the sheet names it', function (): void {
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray([['sku', 'name'], ['A1', 'Shirt']]);

    $picture = new MemoryDrawing;
    $picture->setImageResource(imagecreatetruecolor(2, 2));
    $picture->setRenderingFunction(MemoryDrawing::RENDERING_PNG);
    $picture->setMimeType(MemoryDrawing::MIMETYPE_DEFAULT);
    $picture->setCoordinates('C2');
    $picture->setWorksheet($book->getActiveSheet());

    $path = 'smart-imports/'.uniqid().'.xlsx';

    Storage::disk('private')->makeDirectory('smart-imports');

    IOFactory::createWriter($book, 'Xlsx')->save($file = Storage::disk('private')->path($path));

    $zip = new ZipArchive;
    $zip->open($file);

    $relations = (string) $zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels');

    preg_match('~<Relationship [^>]*Type="[^"]*/drawing"[^>]*/>~', $relations, $drawing);

    $copies = implode('', array_map(fn (int $copy): string => (string) preg_replace('/Id="[^"]*"/', "Id=\"rIdCopy{$copy}\"", $drawing[0]), range(1, 5)));

    $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', str_replace('</Relationships>', $copies.'</Relationships>', $relations));
    $zip->close();

    $run = SmartImportRun::query()->create(['file_name' => 'feed.xlsx', 'file_path' => $path, 'state' => RunState::Analysing]);

    app(SheetPictures::class)->collect($run, 'Worksheet');

    expect(app(MediaLibrary::class)->files($run->fresh()))->toHaveCount(1);
});

it('looks at no more references of a cell than a gallery may hold', function (): void {
    config(['media.gallery.max_files' => 2]);

    $attribute = Attribute::factory()->create(['type' => 'gallery', 'value_per_locale' => 0, 'value_per_channel' => 0]);

    $run = SmartImportRun::query()->create([
        'file_name'  => 'feed.csv',
        'state'      => RunState::Importing,
        'definition' => ['defaults' => ['family' => 'default', 'locale' => 'en_US']],
    ]);

    $row = $run->rows()->create([
        'number'   => 2,
        'sku'      => 'A-1',
        'status'   => RowStatus::Ready->value,
        'fields'   => [['to' => $attribute->code, 'locale' => null, 'channel' => null, 'currency' => null, 'value' => 'a.png, b.png, c.png, d.png, e.png']],
        'problems' => [],
    ]);

    app(MediaCollector::class)->collect($run, 0, 30);

    expect(array_column($row->fresh()->problems, 'value'))->toBe(['a.png', 'b.png']);
});

it('reads as many related products from a cell as the importer does, and knows them without loading them', function (): void {
    config(['smart_import.limits.related_skus' => 3]);

    Product::factory()->simple()->create(['sku' => 'KNOWN-1']);

    $run = SmartImportRun::query()->create(['file_name' => 'feed.csv', 'state' => RunState::Checking]);
    $recipe = app(RecipeFactory::class)->make(['version' => 1, 'targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default']]);
    $section = AbstractType::ASSOCIATION_SECTIONS[0];

    $row = fn (int $number, string $sku, string $related): SmartImportRow => $run->rows()->create([
        'number'   => $number,
        'sku'      => $sku,
        'status'   => RowStatus::Ready->value,
        'fields'   => [['to' => $section, 'locale' => null, 'channel' => null, 'currency' => null, 'value' => $related]],
        'problems' => [],
    ]);

    $rows = collect(range(2, 31))->map(fn (int $number): SmartImportRow => $row($number, "A-{$number}", 'KNOWN-1, A-2, GONE-'.$number.', GONE-PAST-THE-LIMIT'));

    $context = new CheckContext($run, $recipe, [], []);

    app(AssociationCheck::class)->check($context, $rows);

    expect($context->problemsOf($rows->first()))->toBe([['code' => 'related_unknown', 'column' => $section, 'level' => 'warn', 'value' => 'GONE-2']])
        ->and($context->problemsOf($rows->last()))->toBe([['code' => 'related_unknown', 'column' => $section, 'level' => 'warn', 'value' => 'GONE-31']]);
});
