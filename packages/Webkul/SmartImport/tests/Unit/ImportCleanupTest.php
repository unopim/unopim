<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Category\Models\Category;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\SmartImport\Analysis\ColumnProfiler;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Exceptions\CannotTransformException;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Publisher;
use Webkul\SmartImport\Readers\CellFormats;
use Webkul\SmartImport\Recipe\SourceRow;
use Webkul\SmartImport\Recipe\Text;
use Webkul\SmartImport\Services\AttributeCreator;
use Webkul\SmartImport\Services\CategoryCreator;
use Webkul\SmartImport\Services\FamilyCreator;
use Webkul\SmartImport\Sources\NameSource;
use Webkul\SmartImport\Transforms\ListTransform;
use Webkul\SmartImport\Transforms\NumberTransform;

it('drops the empty list entries an export leaves at the end of a value', function (string $value, string $expected): void {
    expect(Text::tidy($value))->toBe($expected);
})->with([
    'pipes'           => ['Nicaraguan|||||||', 'Nicaraguan'],
    'semicolons'      => ['Dominican ; ;', 'Dominican'],
    'inner separator' => ['Nicaraguan|Honduran', 'Nicaraguan|Honduran'],
    'only separators' => ['|||', ''],
]);

it('tidies a cell with a long run of blanks inside without backtracking', function (): void {
    $cell = 'Shirt'.str_repeat(' ', 50000).'blue|;';

    expect(Text::tidy($cell))->toBe('Shirt'.str_repeat(' ', 50000).'blue');
});

it('counts numbers typed as text in a csv file', function (): void {
    $rows = [
        new SourceRow(2, ['Retail' => '155.4', 'Ring' => '55', 'Length' => '5-1/2']),
        new SourceRow(3, ['Retail' => '159.6', 'Ring' => '60', 'Length' => '6']),
    ];

    $profiles = collect((new ColumnProfiler)->profile(['Retail', 'Ring', 'Length'], $rows))->keyBy('column');

    expect($profiles['Retail']->plainNumbers)->toBe(2)
        ->and($profiles['Ring']->plainNumbers)->toBe(2)
        ->and($profiles['Length']->plainNumbers)->toBe(1);
});

it('reads a price word inside a joined column name', function (): void {
    $creator = app(AttributeCreator::class);

    expect($creator->type(['column' => 'RetailPrice', 'filled' => 75, 'distinct' => 45, 'samples' => ['155.4', '159.6']], 'USD'))->toBe('price')
        ->and($creator->type(['column' => 'Retail Price', 'filled' => 75, 'distinct' => 45, 'samples' => ['155.4']], 'USD'))->toBe('price')
        ->and($creator->type(['column' => 'Ring', 'filled' => 75, 'distinct' => 8, 'samples' => ['55', '60']], 'USD'))->not->toBe('price');
});

it('gives a csv number column a number check', function (): void {
    $run = SmartImportRun::query()->create([
        'file_name'  => 'export.csv',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US']],
        'analysis'   => ['columns' => [['column' => 'SalesRank', 'filled' => 3, 'distinct' => 3, 'samples' => ['222', '1046', '1045'], 'numbers' => 0, 'plainNumbers' => 3]]],
    ]);

    expect(app(AttributeCreator::class)->preview($run, 'default', null, 'en_US')[0]['type'] ?? null)->toBe('number');
});

it('keeps barcodes and zero-led codes out of the number check', function (string $column, array $samples): void {
    $run = SmartImportRun::query()->create([
        'file_name'  => 'export.csv',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US']],
        'analysis'   => ['columns' => [['column' => $column, 'filled' => 2, 'distinct' => 2, 'samples' => $samples, 'numbers' => 0, 'plainNumbers' => 2]]],
    ]);

    expect(app(AttributeCreator::class)->preview($run, 'default', null, 'en_US')[0]['type'] ?? null)->toBe('text');
})->with([
    'barcode name'   => ['Barcode', ['5201234567890', '5201234567891']],
    'leading zero'   => ['Supplier Ref', ['0123', '4567']],
    'long digit run' => ['Supplier XML Code', ['150640112', '132437142']],
]);

it('matches the product type field only when the values are product types', function (): void {
    $names = app(NameSource::class);

    expect($names->fits('type', ['simple', 'configurable']))->toBeTrue()
        ->and($names->fits('type', ['ITEM_SKU', 'ITEM_GROUP']))->toBeFalse();
});

it('matches a column named after a category list to the categories', function (): void {
    expect(NameSource::key('CategoryList'))->toBe(NameSource::key('category list'))
        ->and(config('smart_import.synonyms.categories'))->toContain('category list');
});

it('builds each missing level of a category path once', function (): void {
    $run = SmartImportRun::query()->create([
        'file_name'  => 'export.csv',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US', 'channel' => 'default']],
    ]);

    $problem = fn (string $path): array => ['code' => 'unknown_category', 'column' => 'categories', 'level' => 'warn', 'value' => $path];

    $run->rows()->create(['number' => 2, 'sku' => 'A-1', 'status' => 'held', 'fields' => [], 'problems' => [$problem('Zq Main > Zq Tools > Brand X > Line One')]]);
    $run->rows()->create(['number' => 3, 'sku' => 'A-2', 'status' => 'held', 'fields' => [], 'problems' => [$problem('Zq Main > Zq Tools > Brand X > Line Two')]]);

    expect(app(CategoryCreator::class)->create($run))->toBe(5);

    $brand = DB::table('categories')->where('code', 'brand_x')->first();

    expect($brand)->not->toBeNull()
        ->and(DB::table('categories')->whereIn('code', ['line_one', 'line_two'])->pluck('parent_id')->unique()->all())->toBe([$brand->id])
        ->and(app(CategoryCreator::class)->create($run))->toBe(0);
});

it('builds a category path in the tree of the channel even when another tree has its top level', function (): void {
    $name = fn (string $value): array => ['locale_specific' => ['en_US' => ['name' => $value]]];
    $root = (int) core()->getDefaultChannel()->root_category_id;

    $otherRoot = Category::factory()->create(['code' => 'zq_other_root', 'parent_id' => null, 'additional_data' => $name('Zq Other')]);
    $foreign = Category::factory()->create(['code' => 'zq_foreign_shed', 'parent_id' => $otherRoot->id, 'additional_data' => $name('Zq Shed')]);

    $run = SmartImportRun::query()->create([
        'file_name'  => 'export.csv',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US', 'channel' => 'default']],
    ]);

    $run->rows()->create(['number' => 2, 'sku' => 'A-1', 'status' => 'held', 'fields' => [], 'problems' => [
        ['code' => 'unknown_category', 'column' => 'categories', 'level' => 'warn', 'value' => 'Zq Shed > Zq Pots'],
    ]]);

    expect(app(Catalog::class)->categoryCode('Zq Shed', 'default'))->toBe('zq_foreign_shed')
        ->and(app(CategoryCreator::class)->create($run))->toBe(2);

    $shed = DB::table('categories')->where('code', 'zq_shed')->first();

    expect((int) $shed->parent_id)->toBe($root)
        ->and((int) DB::table('categories')->where('code', 'zq_pots')->value('parent_id'))->toBe((int) $shed->id)
        ->and(DB::table('categories')->where('parent_id', $foreign->id)->exists())->toBeFalse()
        ->and(app(Catalog::class)->categoryCode('Zq Shed', 'default'))->toBe('zq_shed')
        ->and(app(Catalog::class)->categoryCode('Zq Other > Zq Shed', 'default'))->toBe('zq_foreign_shed');
});

it('prefers the option labelled like the value over another option with that code', function (): void {
    $attribute = Attribute::factory()->create(['code' => 'wrapper_test', 'type' => 'select']);

    $attribute->options()->create(['code' => 'nicaraguan', 'en_US' => ['label' => 'Nicaraguan|||']]);
    $attribute->options()->create(['code' => 'nicaraguan_2', 'en_US' => ['label' => 'Nicaraguan']]);

    expect(app(Catalog::class)->optionCode($attribute->fresh(), 'Nicaraguan'))->toBe('nicaraguan_2')
        ->and(app(Catalog::class)->optionCode($attribute->fresh(), 'nicaraguan_2'))->toBe('nicaraguan_2');
});

it('treats placeholder cells as empty', function (string $value, bool $isPlaceholder): void {
    expect(Text::isPlaceholder($value))->toBe($isPlaceholder);
})->with([
    'n/a'       => ['N/A', true],
    'dash'      => [' - ', true],
    'real word' => ['None of these', false],
    'country'   => ['NA', false],
]);

it('matches option spellings that differ only in case, spacing or punctuation', function (): void {
    expect(Catalog::looseKey('Fabrica A.B. Mills Tools S.A.'))->toBe(Catalog::looseKey('Fabrica AB Mills Tools SA'))
        ->and(Catalog::looseKey('Medium-Full'))->toBe(Catalog::looseKey('medium full'))
        ->and(Catalog::looseKey('7.5'))->toBeNull()
        ->and(Catalog::looseKey('...'))->toBeNull();
});

it('reads SKU lists from a packed list', function (string $target, array $samples, array $transform): void {
    expect(app(Targets::class)->transforms('default', $target, null, $samples))->toBe([$transform]);
})->with([
    'shift4shop variants' => ['children', ['ABC-04-Red_Sm~False~0~False|ABC-04-Red_Lg~False~0~False'], ['name' => 'list', 'separator' => '|', 'before' => '~']],
    'plain variants'      => ['children', ['A-1,A-2'], ['name' => 'list', 'separator' => ',']],
    'shift4shop related'  => ['related_products', ['XYZ-TAB-01~False~~False~0~|XYZ-CHA-05~False~~False~0~'], ['name' => 'list', 'separator' => '|', 'before' => '~']],
    'semicolon up-sells'  => ['up_sells', ['B-1;B-2'], ['name' => 'list', 'separator' => ';']],
]);

it('turns a packed variant list into the SKUs it names', function (): void {
    expect((new ListTransform)->apply('ABC-04-Red_Sm~False~0~False~0~|ABC-04-Red_Lg~False~0~False~0~', ['separator' => '|', 'before' => '~']))
        ->toBe('ABC-04-Red_Sm,ABC-04-Red_Lg');
});

it('reads fractions only when they convert exactly', function (string $value, ?string $number): void {
    $read = fn (): string => app(NumberTransform::class)->apply($value, []);

    $number === null
        ? expect($read)->toThrow(CannotTransformException::class)
        : expect($read())->toBe($number);
})->with([
    'mixed with dash'   => ['5-1/2', '5.5'],
    'mixed with space'  => ['6 1/4', '6.25'],
    'proper fraction'   => ['1/8', '0.125'],
    'negative'          => ['-2-3/4', '-2.75'],
    'repeating decimal' => ['1/3', null],
    'date-like'         => ['12/05', null],
]);

it('names the shared gallery without the number of the first image column', function (): void {
    $images = fn (string $column): array => ['column' => $column, 'filled' => 2, 'distinct' => 2, 'samples' => ['https://cdn.example.test/a.jpg', 'https://cdn.example.test/b.jpg'], 'numbers' => 0, 'plainNumbers' => 0];

    $run = SmartImportRun::query()->create([
        'file_name'  => 'supplier.xlsx',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US']],
        'analysis'   => ['columns' => [$images('Image 2 URL'), $images('Image 3 URL')]],
    ]);

    $plan = app(AttributeCreator::class)->preview($run, 'default', null, 'en_US');

    expect(array_unique(array_column($plan, 'code')))->toHaveCount(1)
        ->and($plan[0]['name'])->not->toContain('2');
});

it('collects only the first hundred distinct missing family codes', function (): void {
    $run = SmartImportRun::query()->create(['file_name' => 'families.csv', 'state' => RunState::NeedsReview]);
    $codes = array_map(fn (int $n): string => 'family_'.$n, range(1, 101));
    $run->rows()->create([
        'number'   => 1,
        'status'   => 'held',
        'fields'   => [],
        'problems' => array_map(fn (string $code): array => ['code' => 'family_unknown', 'value' => $code], [$codes[0], ...$codes]),
    ]);

    $missing = (new ReflectionMethod(FamilyCreator::class, 'missing'))->invoke(app(FamilyCreator::class), $run);

    expect($missing)->toBe(array_slice($codes, 0, 100));
});

it('creates the families a file names as copies of the chosen family', function (): void {
    $run = SmartImportRun::query()->create([
        'file_name'  => 'export.xlsx',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US', 'channel' => 'default']],
    ]);

    $problem = fn (string $family): array => ['code' => 'family_unknown', 'column' => 'attribute_family', 'value' => $family];

    $run->rows()->create(['number' => 2, 'sku' => 'F-1', 'status' => 'held', 'fields' => [], 'problems' => [$problem('zq_clothing')]]);
    $run->rows()->create(['number' => 3, 'sku' => 'F-2', 'status' => 'held', 'fields' => [], 'problems' => [$problem('zq_clothing')]]);
    $run->rows()->create(['number' => 4, 'sku' => 'F-3', 'status' => 'held', 'fields' => [], 'problems' => [$problem('Zq Shoes & Bags')]]);

    expect(app(FamilyCreator::class)->create($run))->toBe(1);

    $attributes = fn (string $code): array => app(AttributeFamilyRepository::class)->findOneByField('code', $code)->customAttributes()->pluck('attributes.code')->sort()->values()->all();

    expect($attributes('zq_clothing'))->toBe($attributes('default'))->not->toBeEmpty()
        ->and(app(Catalog::class)->family('zq_clothing'))->not->toBeNull()
        ->and(DB::table('attribute_families')->where('code', 'like', 'Zq Shoes%')->exists())->toBeFalse()
        ->and(app(FamilyCreator::class)->create($run))->toBe(0);
});

it('writes a value the importer reads back whole and a spreadsheet keeps in one field', function (string $value): void {
    Bus::fake();
    $this->loginAsAdmin();
    $disk = Storage::fake('private');
    $run = SmartImportRun::query()->forceCreate(['file_name' => 'supplier.csv', 'state' => RunState::Importing, 'admin_id' => auth('admin')->id()]);
    $row = ['name' => $value, 'sku' => 'SKU-1'];
    $disk->put("smart-imports/publishing/{$run->id}/0.jsonl", json_encode($row, JSON_THROW_ON_ERROR)."\n");
    $track = app(Publisher::class)->handOver($run, [0, 0, 1, 1]);
    $source = app(Import::class)->setImport($track)->getSource();
    $source->rewind();

    $stream = $disk->readStream($track->file_path);
    fgetcsv($stream, separator: ';', escape: '');
    $fields = fgetcsv($stream, separator: ';', escape: '');
    fclose($stream);

    expect($source->current())->toBe($row)
        ->and($fields)->toBe(array_values($row));
})->with([
    'quote after a backslash' => ['X\\";1+1;Z'],
    'backslash at the end'    => ['C:\\dir;\\'],
    'only the two'            => ['\\"'],
    'quoted speech'           => ['he said "hi\\" ok'],
    'plain text'              => ['Brass padlock; 50mm'],
]);

it('keeps the existing CSV escape convention for other files on an import profile', function (array $filters): void {
    $disk = Storage::fake('private');
    $disk->put('replacement.csv', "sku;name\n".'A-1;"Frame \"wide\""'."\n");
    $track = new JobTrack(['file_path' => 'replacement.csv', 'field_separator' => ';', 'meta' => ['filters' => $filters]]);
    $source = app(Import::class)->setImport($track)->getSource();
    $source->rewind();

    expect($source->current())->toBe(['sku' => 'A-1', 'name' => 'Frame \"wide\"']);
})->with(['existing profile' => [[]], 'replaced file' => [['rfc4180_file' => 'original.csv']]]);

it('answers for every row of a sheet, styled or not, and stops past the cell limit', function (): void {
    $formats = new class extends CellFormats
    {
        public function walk(string $xml, array $styles): array
        {
            $reader = new XMLReader;
            $reader->XML($xml);

            return iterator_to_array($this->stream($reader, $styles));
        }
    };

    $sheet = '<sheetData><row r="1"><c r="A1" s="0"/></row><row r="2"><c r="B2" s="3"/></row><row r="3"><c r="A3"/><c r="B3"/></row></sheetData>';

    expect($formats->walk($sheet, [3 => '000']))->toBe([1 => [], 2 => [1 => '000'], 3 => []]);

    config(['smart_import.limits.stream_cells' => 4]);

    expect(array_keys($formats->walk($sheet, [3 => '000'])))->toBe([1, 2]);
});
