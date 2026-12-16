<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Services\VariantStructureWriter;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunChecker;

function smartImportCheckedRun(string $csv, array $targets, array $axes = []): SmartImportRun
{
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', $csv);

    $run = SmartImportRun::query()->create([
        'file_name'  => 'variants.csv',
        'file_path'  => $path,
        'state'      => RunState::Checking,
        'definition' => [
            'version'  => 1,
            'targets'  => array_map(fn (string $to, string $from): array => ['from' => $from, 'to' => $to], $targets, array_keys($targets)),
            'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US'],
            'source'   => ['sheet' => 'csv', 'header_row' => 1],
            'variants' => ['axes' => $axes],
        ],
    ]);

    app(RunChecker::class)->check($run);

    return $run->refresh();
}

beforeEach(function (): void {
    $this->loginAsAdmin();
});

it('makes one parent for the rows that share a group value', function (): void {
    $uid = strtolower(uniqid('zq'));

    $run = smartImportCheckedRun("sku,name,handle\n{$uid}-s,Tee,{$uid}\n{$uid}-m,Tee,{$uid}\n{$uid}-cap,Cap,\n", ['sku' => 'sku', 'name' => 'name', 'handle' => 'group']);

    $parent = $run->rows()->where('generated', true)->sole();

    expect($parent->sku)->toBe($uid)
        ->and($parent->type)->toBe('configurable')
        ->and($run->rows()->where('parent_sku', $uid)->orderBy('sku')->pluck('sku')->all())->toBe(["{$uid}-m", "{$uid}-s"])
        ->and($run->rows()->where('sku', "{$uid}-cap")->value('parent_sku'))->toBeNull();
});

it('links the variants a parent row lists', function (): void {
    $uid = strtolower(uniqid('zq'));

    $run = smartImportCheckedRun("sku,type,children\n{$uid},configurable,\"{$uid}-a,{$uid}-b\"\n{$uid}-a,simple,\n{$uid}-b,simple,\n", ['sku' => 'sku', 'type' => 'type', 'children' => 'children']);

    expect($run->rows()->where('parent_sku', $uid)->orderBy('sku')->pluck('sku')->all())->toBe(["{$uid}-a", "{$uid}-b"])
        ->and($run->rows()->where('generated', true)->exists())->toBeFalse();
});

it('matches listed children case insensitively and excludes the parent itself', function (): void {
    $run = smartImportCheckedRun("sku,type,children\nTEE,configurable,\"tee,tee-blue\"\nTEE-BLUE,simple,\n", ['sku' => 'sku', 'type' => 'type', 'children' => 'children']);

    expect($run->rows()->where('sku', 'TEE-BLUE')->value('parent_sku'))->toBe('TEE')
        ->and($run->rows()->where('sku', 'TEE')->value('parent_sku'))->toBeNull();
});

it('names the parent apart when a simple product already has the group value as its sku', function (): void {
    $uid = strtolower(uniqid('zq'));

    Product::factory()->simple()->create(['sku' => $uid]);

    $run = smartImportCheckedRun("sku,name,handle\n{$uid}-s,Tee,{$uid}\n{$uid}-m,Tee,{$uid}\n", ['sku' => 'sku', 'name' => 'name', 'handle' => 'group']);

    expect($run->rows()->where('generated', true)->sole()->sku)->toBe("{$uid}-parent")
        ->and($run->rows()->where('parent_sku', "{$uid}-parent")->count())->toBe(2);
});

it('gives the family a variant structure for the axes when it has none', function (): void {
    $uid = strtolower(uniqid('zq'));
    $family = AttributeFamily::query()->where('code', 'default')->firstOrFail();

    VariantStructure::query()->where('attribute_family_id', $family->id)->get()
        ->filter(fn (VariantStructure $structure): bool => $structure->axes()->with('attribute:id,code')->get()->pluck('attribute.code')->all() === ['color'])
        ->each(function (VariantStructure $structure): void {
            app(VariantStructureWriter::class)->delete($structure);
        });

    $csv = "sku,name,color,handle\n{$uid}-r,Tee red,Red,{$uid}\n{$uid}-b,Tee blue,Blue,{$uid}\n";
    $targets = ['sku' => 'sku', 'name' => 'name', 'color' => 'color', 'handle' => 'group'];

    $run = smartImportCheckedRun($csv, $targets, ['color']);
    expect(app(Catalog::class)->structure('default', ['color']))->toBeNull();
    $run->update(['state' => RunState::Importing]);
    app(RunChecker::class)->check($run);

    $structure = app(Catalog::class)->structure('default', ['color']);

    expect($structure)->not->toBeNull()
        ->and($structure->levels)->toBe(1)
        ->and($structure->placements->where('level', 'variant')->pluck('attribute.code')->all())->toContain('name')
        ->and($structure->placements->pluck('attribute.code')->all())->not->toContain('color');

    app(RunChecker::class)->check($run);

    expect(VariantStructure::query()->where('attribute_family_id', $family->id)->where('code', 'like', 'by_color%')->count())->toBe(1);
});

it('charges the lines every staging slice reads to one budget for the file', function (): void {
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', "sku,name\nA-1,One\nA-2,Two\nA-3,Three\n");

    $run = SmartImportRun::query()->create([
        'file_name'  => 'budget.csv',
        'file_path'  => $path,
        'state'      => RunState::Checking,
        'definition' => [
            'version'  => 1,
            'targets'  => [['from' => 'sku', 'to' => 'sku'], ['from' => 'name', 'to' => 'name']],
            'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US'],
            'source'   => ['sheet' => 'csv', 'header_row' => 1],
        ],
    ]);

    config(['smart_import.limits.stream_rows' => 4, 'smart_import.limits.staging_passes' => 1]);

    $checker = app(RunChecker::class);

    expect($checker->checkSlice($run, null, 60))->toBeNull();

    $checker->checkSlice($run, ['stage', 1, 1], 60);
})->throws(UnreadableFileException::class);

it('charges the blank lines a reader walks past to the read budget', function (): void {
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', "sku,name\n".str_repeat("\n", 50)."A-1,One\n");

    $run = SmartImportRun::query()->create([
        'file_name'  => 'blank.csv',
        'file_path'  => $path,
        'state'      => RunState::Checking,
        'definition' => [
            'version'  => 1,
            'targets'  => [['from' => 'sku', 'to' => 'sku'], ['from' => 'name', 'to' => 'name']],
            'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US'],
            'source'   => ['sheet' => 'csv', 'header_row' => 1],
        ],
    ]);

    config(['smart_import.limits.stream_rows' => 10, 'smart_import.limits.staging_passes' => 1]);

    app(RunChecker::class)->checkSlice($run, null, 60);
})->throws(UnreadableFileException::class);

it('holds a group with more rows than a product may have variants', function (): void {
    config(['smart_import.limits.variants' => 2]);

    $uid = strtolower(uniqid('zq'));

    $run = smartImportCheckedRun("sku,name,handle\n{$uid}-s,Tee,{$uid}\n{$uid}-m,Tee,{$uid}\n{$uid}-l,Tee,{$uid}\n", ['sku' => 'sku', 'name' => 'name', 'handle' => 'group']);

    $parent = $run->rows()->where('generated', true)->sole();

    expect($parent->sku)->toBe($uid)
        ->and(array_column($parent->problems, 'code'))->toContain('too_many_variants')
        ->and($run->rows()->where('parent_sku', $uid)->count())->toBe(3)
        ->and($run->rows()->where('parent_sku', $uid)->where('status', '!=', 'held')->count())->toBe(0);
});

it('looks up the skus of every group and variant list once rather than once for each', function (): void {
    $uid = strtolower(uniqid('zq'));

    $lines = ['sku,type,children,handle'];

    foreach (range(1, 4) as $group) {
        $lines[] = "{$uid}-g{$group}-s,simple,,{$uid}-g{$group}";
        $lines[] = "{$uid}-g{$group}-m,simple,,{$uid}-g{$group}";
    }

    foreach (range(1, 3) as $list) {
        $lines[] = "{$uid}-p{$list},configurable,\"{$uid}-p{$list}-a,{$uid}-p{$list}-b\",";
        $lines[] = "{$uid}-p{$list}-a,simple,,";
        $lines[] = "{$uid}-p{$list}-b,simple,,";
    }

    $lookups = ['run' => 0, 'catalog' => 0];

    DB::listen(function (QueryExecuted $query) use (&$lookups): void {
        $lookups['run'] += (int) (preg_match('/select distinct\s+\W?sku_key\W/i', $query->sql) === 1);
        $lookups['catalog'] += (int) (preg_match('/select\s+\W?sku\W+from\s+\W?'.DB::getTablePrefix().'products\W/i', $query->sql) === 1);
    });

    $run = smartImportCheckedRun(implode("\n", $lines)."\n", ['sku' => 'sku', 'type' => 'type', 'children' => 'children', 'handle' => 'group']);

    expect($lookups)->toBe(['run' => 2, 'catalog' => 1])
        ->and($run->rows()->where('generated', true)->orderBy('sku')->pluck('sku')->all())->toBe(array_map(fn (int $group): string => "{$uid}-g{$group}", range(1, 4)))
        ->and($run->rows()->where('parent_sku', "{$uid}-p2")->orderBy('sku')->pluck('sku')->all())->toBe(["{$uid}-p2-a", "{$uid}-p2-b"]);
});

it('groups rows whose group value differs only in letter case, naming the parent as the file writes it', function (): void {
    $uid = strtolower(uniqid('zq'));
    $handle = 'Tee-'.strtoupper($uid);

    $run = smartImportCheckedRun("sku,name,handle\n{$uid}-s,Tee,{$handle}\n{$uid}-m,Tee,".strtolower($handle)."\n{$uid}-l,Tee,".strtoupper($handle)."\n", ['sku' => 'sku', 'name' => 'name', 'handle' => 'group']);

    $parent = $run->rows()->where('generated', true)->sole();

    expect($parent->sku)->toBe($handle)
        ->and($run->rows()->where('parent_sku', $handle)->orderBy('sku')->pluck('sku')->all())->toBe(["{$uid}-l", "{$uid}-m", "{$uid}-s"]);
});
