<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Models\Product;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Checks\VariantCheck;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\RecipeFactory;

function makeVariantAxisParent(string $sku): Product
{
    $attribute = Attribute::factory()->withOptionCodes(['red', '0'])->create(['type' => 'select']);
    $parent = Product::factory()->configurable()->create(['sku' => $sku]);
    $parent->super_attributes()->attach($attribute);

    return $parent;
}

it('keeps the axis value an existing variant has, a zero option code included', function (?string $stored, bool $held): void {
    $parent = makeVariantAxisParent('ZQ-AXIS-P');
    $axis = $parent->super_attributes->first()->code;

    $variant = Product::factory()->simple()->create([
        'sku'       => 'ZQ-AXIS-V',
        'parent_id' => $parent->id,
        'values'    => ['common' => $stored === null ? [] : [$axis => $stored]],
    ]);

    $run = SmartImportRun::query()->create(['file_name' => 'feed.csv', 'state' => RunState::Checking]);
    $recipe = app(RecipeFactory::class)->make(['version' => 1, 'targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default']]);

    $row = $run->rows()->create([
        'number'     => 2,
        'sku'        => 'ZQ-AXIS-V',
        'parent_sku' => 'ZQ-AXIS-P',
        'status'     => RowStatus::Ready->value,
        'fields'     => [],
        'problems'   => [],
    ]);

    $context = new CheckContext($run, $recipe, ['zq-axis-p' => $parent, 'zq-axis-v' => $variant], []);

    app(VariantCheck::class)->check($context, collect([$row]));

    expect(in_array('axis_empty', array_column($context->problemsOf($row), 'code'), true))->toBe($held);
})->with([
    'zero option code' => ['0', false],
    'no value'         => [null, true],
]);

it('compares the resulting axis values across partially updated variants', function (?string $incoming, bool $alike): void {
    $parent = makeVariantAxisParent('ZQ-PARENT');
    $axis = $parent->super_attributes->first()->code;
    $run = SmartImportRun::query()->create(['file_name' => 'variants.csv', 'state' => RunState::Checking]);
    $recipe = app(RecipeFactory::class)->make(['version' => 1, 'targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default']]);
    $row = $run->rows()->create(['number' => 1, 'sku' => $parent->sku, 'type' => 'configurable', 'status' => RowStatus::Ready, 'fields' => [], 'problems' => []]);

    foreach (['red', '0'] as $index => $stored) {
        $sku = 'ZQ-VARIANT-'.$index;
        Product::factory()->simple()->create(['sku' => $sku, 'parent_id' => $parent->id, 'values' => ['common' => [$axis => $stored]]]);
        $run->rows()->create([
            'number'     => $index + 2,
            'sku'        => $sku,
            'parent_sku' => $parent->sku,
            'status'     => RowStatus::Ready,
            'fields'     => $index === 0 && $incoming !== null ? [['to' => $axis, 'value' => $incoming]] : [],
            'problems'   => [],
        ]);
    }

    $context = new CheckContext($run, $recipe, [strtolower($parent->sku) => $parent], []);
    app(VariantCheck::class)->check($context, collect([$row]));

    expect(in_array('variants_alike', array_column($context->problemsOf($row), 'code'), true))->toBe($alike);
})->with(['distinct stored values' => [null, false], 'incoming matches stored zero' => ['0', true]]);
