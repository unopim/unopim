<?php

use Webkul\Product\Models\Product;
use Webkul\Product\Type\AbstractType;
use Webkul\SmartImport\Checks\AssociationCheck;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\RecipeFactory;

it('recognizes only the exact related SKUs that the importer can link', function (array $known, string $related, array $expected): void {
    foreach ($known as $sku) {
        Product::factory()->simple()->create(['sku' => $sku]);
    }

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
    'same letter case'  => [['ZQ-REL-1'], 'ZQ-REL-1', []],
    'other letter case' => [['ZQ-REL-1'], 'zq-rel-1', ['related_unknown' => 'zq-rel-1']],
    'numeric SKUs'      => [['01', '1'], '01,1', []],
]);
