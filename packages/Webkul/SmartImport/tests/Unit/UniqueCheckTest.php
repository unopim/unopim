<?php

use Illuminate\Support\Facades\DB;
use Webkul\Product\Models\Product;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Checks\UniqueCheck;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\RecipeFactory;

it('holds a row whose unique value another product of the catalog already has', function (): void {
    DB::table('attributes')->where('code', 'url_key')->update(['is_unique' => 1, 'value_per_locale' => 0, 'value_per_channel' => 0]);

    $owner = Product::factory()->simple()->create(['sku' => 'OWNER-1', 'values' => ['common' => ['sku' => 'OWNER-1', 'url_key' => 'duffle-bag']]]);

    $run = SmartImportRun::query()->create(['file_name' => 'magento.csv', 'state' => RunState::Checking]);
    $recipe = app(RecipeFactory::class)->make(['version' => 1, 'targets' => [['from' => 'url_key', 'to' => 'url_key']], 'defaults' => ['family' => 'default']]);

    $row = fn (string $sku, string $key): SmartImportRow => $run->rows()->create([
        'number'   => 2,
        'sku'      => $sku,
        'status'   => RowStatus::Ready->value,
        'fields'   => [['to' => 'url_key', 'locale' => null, 'channel' => null, 'currency' => null, 'value' => $key]],
        'problems' => [],
    ]);

    $taken = $row('NEW-1', 'duffle-bag');
    $same = $row($owner->sku, 'duffle-bag');
    $free = $row('NEW-2', 'other-bag');

    $context = new CheckContext($run, $recipe, [], []);
    app(UniqueCheck::class)->check($context, collect([$taken, $same, $free]));

    expect($context->problemsOf($taken))->toBe([['code' => 'value_in_catalog', 'column' => 'url_key', 'level' => 'hold', 'value' => $owner->sku]])
        ->and($context->problemsOf($same))->toBe([])
        ->and($context->problemsOf($free))->toBe([]);
});
