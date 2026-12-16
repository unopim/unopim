<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\Category\Models\Category;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\Product\Models\Product;
use Webkul\SmartImport\Checks\ChangeCheck;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Publisher;
use Webkul\SmartImport\Services\ChannelScope;
use Webkul\SmartImport\Services\RunChecker;
use Webkul\SmartImport\Services\RunPresenter;

function smartImportChangesRun(string $csv, array $targets): SmartImportRun
{
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', $csv);

    $run = SmartImportRun::query()->create([
        'file_name'  => 'changes.csv',
        'file_path'  => $path,
        'state'      => RunState::Checking,
        'definition' => [
            'version'  => 1,
            'targets'  => $targets,
            'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US', 'currency' => 'USD'],
            'source'   => ['sheet' => 'csv', 'header_row' => 1],
        ],
    ]);

    $run->update(['totals' => app(RunChecker::class)->check($run)]);

    return $run->refresh();
}

function smartImportExistingProduct(string $sku, array $values): Product
{
    return Product::factory()->simple()->create([
        'sku'                 => $sku,
        'attribute_family_id' => AttributeFamily::query()->where('code', 'default')->value('id'),
        'values'              => array_replace_recursive(['common' => ['sku' => $sku]], $values),
    ]);
}

function smartImportInDefaultFamily(Attribute $attribute): void
{
    $group = DB::table('attribute_family_group_mappings')
        ->join('attribute_families', 'attribute_families.id', '=', 'attribute_family_group_mappings.attribute_family_id')
        ->where('attribute_families.code', 'default')
        ->value('attribute_family_group_mappings.id');

    DB::table('attribute_group_mappings')->insert(['attribute_family_group_id' => $group, 'attribute_id' => $attribute->id, 'position' => 99]);
}

function smartImportChanges(SmartImportRun $run, string $sku, bool $withScope = false): array
{
    $changes = array_values(array_filter($run->rows()->where('sku', $sku)->sole()->problems, fn (array $problem): bool => $problem['code'] === 'value_changes'));

    return $withScope ? $changes : array_map(fn (array $change): array => Arr::except($change, 'scope'), $changes);
}

beforeEach(function (): void {
    $this->loginAsAdmin();

    DB::table('attributes')->where('code', '!=', 'sku')->update(['is_required' => 0]);

    $this->sku = strtoupper(uniqid('ZQ'));
});

it('runs as the last check', function (): void {
    expect(array_key_last(config('smart_import.checks')))->toBe('changes')
        ->and(config('smart_import.checks.changes'))->toBe(ChangeCheck::class);
});

it('notes a value that will change', function (): void {
    smartImportExistingProduct($this->sku, ['channel_locale_specific' => ['default' => ['en_US' => ['name' => 'Old']]]]);

    $run = smartImportChangesRun("sku,name\n{$this->sku},New\n", [['from' => 'sku', 'to' => 'sku'], ['from' => 'name', 'to' => 'name']]);

    expect(smartImportChanges($run, $this->sku))->toEqual([['code' => 'value_changes', 'column' => 'name', 'level' => 'note', 'value' => 'Old', 'new' => 'New']])
        ->and($run->rows()->where('sku', $this->sku)->sole()->status)->toBe(RowStatus::Ready);
});

it('notes each scope of a field that changes', function (): void {
    app(ChannelScope::class)->add('default', 'locale', 'de_DE');

    smartImportExistingProduct($this->sku, ['channel_locale_specific' => ['default' => ['en_US' => ['name' => 'A'], 'de_DE' => ['name' => 'B']]]]);

    $run = smartImportChangesRun("sku,Name EN,Name DE\n{$this->sku},X,Y\n", [
        ['from' => 'sku', 'to' => 'sku'],
        ['from' => 'Name EN', 'to' => 'name', 'locale' => 'en_US'],
        ['from' => 'Name DE', 'to' => 'name', 'locale' => 'de_DE'],
    ]);

    $presenter = app(RunPresenter::class);
    $labels = $presenter->labels($run);
    $changes = collect(smartImportChanges($run, $this->sku, withScope: true))->keyBy('new');

    expect($changes->keys()->sort()->values()->all())->toBe(['X', 'Y'])
        ->and($changes['X']['value'])->toBe('A')
        ->and($changes['Y']['value'])->toBe('B')
        ->and($presenter->describe($changes['X'], $labels))->toContain('en_US')->toContain('A')->toContain('X')
        ->and($presenter->describe($changes['Y'], $labels))->toContain('de_DE')->toContain('B')->toContain('Y')
        ->and(array_column($presenter->changes($run), 'count', 'column'))->toBe(['name' => 1]);
});

it('ignores the same value written differently', function (string $type, mixed $stored, string $cell): void {
    $attribute = match ($type) {
        'price' => Attribute::query()->where('code', 'price')->sole(),
        default => Attribute::factory()->create(['code' => 'zq_'.$type, 'type' => $type, 'value_per_locale' => 0, 'value_per_channel' => 0, 'is_required' => 0]),
    };

    if ($type === 'price') {
        $attribute->update(['value_per_locale' => 0, 'value_per_channel' => 0]);
    } else {
        smartImportInDefaultFamily($attribute);
    }

    if ($type === 'select') {
        AttributeOption::query()->create(['attribute_id' => $attribute->id, 'code' => 'zq_red', 'en_US' => ['label' => 'Deep Red']]);
    }

    smartImportExistingProduct($this->sku, ['common' => [$attribute->code => $stored]]);

    $run = smartImportChangesRun("sku,value\n{$this->sku},{$cell}\n", [['from' => 'sku', 'to' => 'sku'], ['from' => 'value', 'to' => $attribute->code]]);

    expect(smartImportChanges($run, $this->sku))->toBe([]);
})->with([
    'price with decimals'      => ['price', ['USD' => '99.00'], '99'],
    'boolean as a number'      => ['boolean', true, '1'],
    'option label for a code'  => ['select', 'zq_red', 'Deep Red'],
    'option code in capitals'  => ['select', 'zq_red', 'ZQ_RED'],
]);

it('compares scoped values in their own slot', function (string $cell, array $expected): void {
    app(ChannelScope::class)->add('default', 'locale', 'de_DE');

    smartImportExistingProduct($this->sku, ['channel_locale_specific' => ['default' => ['en_US' => ['name' => 'A'], 'de_DE' => ['name' => 'B']]]]);

    $run = smartImportChangesRun("sku,Name (de_DE)\n{$this->sku},{$cell}\n", [['from' => 'sku', 'to' => 'sku'], ['from' => 'Name (de_DE)', 'to' => 'name', 'locale' => 'de_DE']]);

    expect(smartImportChanges($run, $this->sku))->toEqual($expected);
})->with([
    'same value'  => ['B', []],
    'other value' => ['C', [['code' => 'value_changes', 'column' => 'name', 'level' => 'note', 'value' => 'B', 'new' => 'C']]],
]);

it('compares a price only with the price in the same currency', function (string $cell, array $expected): void {
    app(ChannelScope::class)->add('default', 'currency', 'EUR');

    Attribute::query()->where('code', 'price')->update(['value_per_locale' => 0, 'value_per_channel' => 0]);

    smartImportExistingProduct($this->sku, ['common' => ['price' => ['USD' => '99', 'EUR' => '80']]]);

    $run = smartImportChangesRun("sku,Price EUR\n{$this->sku},{$cell}\n", [['from' => 'sku', 'to' => 'sku'], ['from' => 'Price EUR', 'to' => 'price', 'currency' => 'EUR']]);

    expect(smartImportChanges($run, $this->sku))->toEqual($expected);
})->with([
    'same amount'  => ['80.00', []],
    'other amount' => ['90', [['code' => 'value_changes', 'column' => 'price (EUR)', 'level' => 'note', 'value' => '80', 'new' => '90']]],
]);

it('keeps the existing value for a blank cell through the import', function (): void {
    $blank = "{$this->sku}-BLANK";
    $filled = "{$this->sku}-FILLED";
    $name = fn (string $sku): ?string => Product::query()->where('sku', $sku)->sole()->values['channel_locale_specific']['default']['en_US']['name'] ?? null;

    smartImportExistingProduct($blank, ['channel_locale_specific' => ['default' => ['en_US' => ['name' => 'Old']]]]);
    smartImportExistingProduct($filled, ['channel_locale_specific' => ['default' => ['en_US' => ['name' => 'Before']]]]);

    $run = smartImportChangesRun("sku,name\n{$blank},\n{$filled},After\n", [['from' => 'sku', 'to' => 'sku'], ['from' => 'name', 'to' => 'name']]);

    expect(smartImportChanges($run, $blank))->toBe([])
        ->and($run->rows()->where('status', RowStatus::Ready->value)->count())->toBe(2);

    Bus::fake();

    $track = app(Publisher::class)->publish($run);
    $lines = array_map(fn (string $line): array => str_getcsv($line, ';', '"', ''), array_values(array_filter(explode("\n", (string) Storage::disk('private')->get($track->file_path)))));
    $published = collect(array_slice($lines, 1))->map(fn (array $line): array => array_combine($lines[0], $line))->keyBy('sku');

    expect($lines[0])->toContain('name')
        ->and($published[$blank]['name'])->toBe('');

    $import = app(Import::class)->setImport(JobTrack::query()->findOrFail($track->id))->setLogger(app('log')->channel('single'));
    $import->validate();

    expect($import->getErrorHelper()->getAllErrors())->toBe([])
        ->and($import->getImport()->state)->toBe(Import::STATE_VALIDATED);

    $import->started();

    foreach (JobTrack::query()->findOrFail($track->id)->batches as $batch) {
        $import->start($batch);
    }

    expect($name($filled))->toBe('After')
        ->and($name($blank))->toBe('Old');
});

it('reports nothing for new products', function (): void {
    $run = smartImportChangesRun("sku,name\n{$this->sku},New\n", [['from' => 'sku', 'to' => 'sku'], ['from' => 'name', 'to' => 'name']]);

    expect(smartImportChanges($run, $this->sku))->toBe([])
        ->and(app(RunPresenter::class)->changes($run))->toBe([]);
});

it('totals changes by field', function (): void {
    Attribute::query()->where('code', 'price')->update(['value_per_locale' => 0, 'value_per_channel' => 0]);

    $csv = "sku,name,price\n";

    foreach (range(1, 3) as $number) {
        smartImportExistingProduct("{$this->sku}-{$number}", [
            'common'                  => ['price' => ['USD' => '10']],
            'channel_locale_specific' => ['default' => ['en_US' => ['name' => "Name {$number}"]]],
        ]);

        $csv .= "{$this->sku}-{$number},".($number === 1 ? 'Renamed' : "Name {$number}").",12\n";
    }

    $run = smartImportChangesRun($csv, [['from' => 'sku', 'to' => 'sku'], ['from' => 'name', 'to' => 'name'], ['from' => 'price', 'to' => 'price']]);

    $changes = app(RunPresenter::class)->changes($run);

    expect(array_map(fn (array $change): array => [$change['column'], $change['count']], $changes))->toBe([['price (USD)', 3], ['name', 1]])
        ->and(array_column(app(RunPresenter::class)->problems($run), 'code'))->not->toContain('value_changes');
});

it('lists a price once per currency', function (): void {
    app(ChannelScope::class)->add('default', 'currency', 'EUR');

    Attribute::query()->where('code', 'price')->update(['value_per_locale' => 0, 'value_per_channel' => 0]);

    smartImportExistingProduct($this->sku, ['common' => ['price' => ['USD' => '99', 'EUR' => '80']]]);

    $run = smartImportChangesRun("sku,Price USD,Price EUR\n{$this->sku},109,90\n", [
        ['from' => 'sku', 'to' => 'sku'],
        ['from' => 'Price USD', 'to' => 'price', 'currency' => 'USD'],
        ['from' => 'Price EUR', 'to' => 'price', 'currency' => 'EUR'],
    ]);

    $changes = app(RunPresenter::class)->changes($run);

    expect(array_column($changes, 'count', 'column'))->toEqualCanonicalizing(['price (USD)' => 1, 'price (EUR)' => 1])
        ->and(array_column($changes, 'label'))->each->toEndWith(')');
});

it('notes nothing for a row held back', function (): void {
    smartImportExistingProduct($this->sku, ['channel_locale_specific' => ['default' => ['en_US' => ['name' => 'Old']]]]);

    $run = smartImportChangesRun("sku,name\n{$this->sku},New\n{$this->sku},Newer\n", [['from' => 'sku', 'to' => 'sku'], ['from' => 'name', 'to' => 'name']]);

    expect($run->rows()->where('status', RowStatus::Held->value)->count())->toBe(2)
        ->and($run->rows()->get()->flatMap(fn (SmartImportRow $row): array => array_column($row->problems, 'code'))->all())->not->toContain('value_changes')
        ->and(app(RunPresenter::class)->changes($run))->toBe([]);
});

it('notes a product switched off', function (): void {
    Product::factory()->simple()->create([
        'sku'                 => $this->sku,
        'status'              => 1,
        'attribute_family_id' => AttributeFamily::query()->where('code', 'default')->value('id'),
        'values'              => ['common' => ['sku' => $this->sku]],
    ]);

    $run = smartImportChangesRun("sku,status\n{$this->sku},false\n", [['from' => 'sku', 'to' => 'sku'], ['from' => 'status', 'to' => 'status']]);

    $changes = smartImportChanges($run, $this->sku);

    expect($changes)->toHaveCount(1)
        ->and($changes[0])->toMatchArray(['column' => 'status', 'value' => 'true', 'level' => 'note'])
        ->and(array_column(app(RunPresenter::class)->changes($run), 'count', 'column'))->toBe(['status' => 1]);
});

it('notes categories that change, in any order', function (string $cell, int $expected): void {
    $first = Category::factory()->create(['code' => 'zq_first']);
    $second = Category::factory()->create(['code' => 'zq_second']);
    Category::factory()->create(['code' => 'zq_third']);

    smartImportExistingProduct($this->sku, ['categories' => [$first->code, $second->code]]);

    $run = smartImportChangesRun("sku,categories\n{$this->sku},\"{$cell}\"\n", [['from' => 'sku', 'to' => 'sku'], ['from' => 'categories', 'to' => 'categories']]);

    expect(array_column(smartImportChanges($run, $this->sku), 'column'))->toBe(array_fill(0, $expected, 'categories'));
})->with([
    'same set'  => ['zq_second,zq_first', 0],
    'other set' => ['zq_first,zq_third', 1],
]);

it('keeps the configured number of changes per row and sums up the rest', function (): void {
    config(['smart_import.changes.per_row' => 20]);

    $codes = [];

    foreach (range(1, 25) as $number) {
        $attribute = Attribute::factory()->create(['code' => "zq_text_{$number}", 'type' => 'text', 'value_per_locale' => 0, 'value_per_channel' => 0, 'is_required' => 0]);

        smartImportInDefaultFamily($attribute);

        $codes[] = $attribute->code;
    }

    smartImportExistingProduct($this->sku, ['common' => array_fill_keys($codes, 'old')]);

    $run = smartImportChangesRun('sku,'.implode(',', $codes)."\n{$this->sku},".implode(',', array_fill(0, 25, 'new'))."\n", [
        ['from' => 'sku', 'to' => 'sku'],
        ...array_map(fn (string $code): array => ['from' => $code, 'to' => $code], $codes),
    ]);

    $problems = $run->rows()->where('sku', $this->sku)->sole()->problems;
    $more = array_values(array_filter($problems, fn (array $problem): bool => $problem['code'] === 'value_changes_more'));

    expect(array_filter($problems, fn (array $problem): bool => $problem['code'] === 'value_changes'))->toHaveCount(20)
        ->and($more)->toHaveCount(1)
        ->and($more[0]['count'])->toBe('5')
        ->and(app(RunPresenter::class)->describe($more[0], []))->toContain('5')
        ->and(array_column(app(RunPresenter::class)->problems($run), 'code'))->not->toContain('value_changes_more')
        ->and(collect(app(RunPresenter::class)->changes($run))->last())->toMatchArray(['column' => 'value_changes_more', 'count' => 1]);
});
