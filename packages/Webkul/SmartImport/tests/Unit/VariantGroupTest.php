<?php

use Illuminate\Support\Facades\Storage;
use Webkul\Product\Models\Product;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunChecker;

function smartImportCheckedRun(string $csv, array $targets): SmartImportRun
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
        ],
    ]);

    app(RunChecker::class)->check($run);

    return $run->refresh();
}

beforeEach(function (): void {
    $this->loginAsAdmin();
});

it('makes one parent for the rows that share a group value', function () {
    $uid = strtolower(uniqid('zq'));

    $run = smartImportCheckedRun("sku,name,handle\n{$uid}-s,Tee,{$uid}\n{$uid}-m,Tee,{$uid}\n{$uid}-cap,Cap,\n", ['sku' => 'sku', 'name' => 'name', 'handle' => 'group']);

    $parent = $run->rows()->where('generated', true)->sole();

    expect($parent->sku)->toBe($uid)
        ->and($parent->type)->toBe('configurable')
        ->and($run->rows()->where('parent_sku', $uid)->orderBy('sku')->pluck('sku')->all())->toBe(["{$uid}-m", "{$uid}-s"])
        ->and($run->rows()->where('sku', "{$uid}-cap")->value('parent_sku'))->toBeNull();
});

it('links the variants a parent row lists', function () {
    $uid = strtolower(uniqid('zq'));

    $run = smartImportCheckedRun("sku,type,children\n{$uid},configurable,\"{$uid}-a,{$uid}-b\"\n{$uid}-a,simple,\n{$uid}-b,simple,\n", ['sku' => 'sku', 'type' => 'type', 'children' => 'children']);

    expect($run->rows()->where('parent_sku', $uid)->orderBy('sku')->pluck('sku')->all())->toBe(["{$uid}-a", "{$uid}-b"])
        ->and($run->rows()->where('generated', true)->exists())->toBeFalse();
});

it('names the parent apart when a simple product already has the group value as its sku', function () {
    $uid = strtolower(uniqid('zq'));

    Product::factory()->simple()->create(['sku' => $uid]);

    $run = smartImportCheckedRun("sku,name,handle\n{$uid}-s,Tee,{$uid}\n{$uid}-m,Tee,{$uid}\n", ['sku' => 'sku', 'name' => 'name', 'handle' => 'group']);

    expect($run->rows()->where('generated', true)->sole()->sku)->toBe("{$uid}-parent")
        ->and($run->rows()->where('parent_sku', "{$uid}-parent")->count())->toBe(2);
});
