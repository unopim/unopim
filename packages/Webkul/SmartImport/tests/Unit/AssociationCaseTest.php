<?php

use Webkul\Product\Models\Product;
use Webkul\Product\Type\AbstractType;
use Webkul\SmartImport\Checks\AssociationCheck;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\RecipeFactory;

it('warns about a related sku written in another letter case, which the importer would drop', function (string $related, array $expected): void {
    Product::factory()->simple()->create(['sku' => 'ZQ-REL-1']);

    $run = SmartImportRun::query()->create(['file_name' => 'feed.csv', 'state' => RunState::Checking]);
    $recipe = app(RecipeFactory::class)->make(['version' => 1, 'targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default']]);
    $section = AbstractType::ASSOCIATION_SECTIONS[0];

    $row = $run->rows()->create([
        'number'   => 2,
        'sku'      => 'ZQ-ROW-1',
        'status'   => RowStatus::Ready->value,
        'fields'   => [['to' => $section, 'locale' => null, 'channel' => null, 'currency' => null, 'value' => $related]],
        'problems' => [],
    ]);

    $context = new CheckContext($run, $recipe, [], []);

    app(AssociationCheck::class)->check($context, collect([$row]));

    expect(array_column($context->problemsOf($row), 'value', 'code'))->toBe($expected);
})->with([
    'same letter case'  => ['ZQ-REL-1', []],
    'other letter case' => ['zq-rel-1', ['related_unknown' => 'zq-rel-1']],
]);
