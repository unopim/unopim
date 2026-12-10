<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunPresenter;

it('shows the label of a chosen option in the products preview, not its code', function () {
    $brand = Attribute::factory()->create(['type' => 'select']);
    $colors = Attribute::factory()->create(['type' => 'multiselect']);

    foreach ([[$brand, 'zq_acme', 'Acme Tools'], [$colors, 'zq_red', 'Deep Red'], [$colors, 'zq_10', 'Navy Blue']] as [$attribute, $code, $label]) {
        AttributeOption::query()->create(['attribute_id' => $attribute->id, 'code' => $code, 'en_US' => ['label' => $label]]);
    }

    $run = SmartImportRun::query()->create([
        'file_name'  => 'products.csv',
        'state'      => RunState::Ready,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US']],
    ]);

    $row = $run->rows()->create(['number' => 2, 'sku' => 'A-1', 'status' => RowStatus::Ready->value, 'problems' => [], 'fields' => [
        ['to' => $brand->code, 'value' => 'zq_acme'],
        ['to' => $colors->code, 'value' => 'zq_red, zq_10'],
        ['to' => 'name', 'value' => 'zq_acme'],
    ]]);

    $presenter = app(RunPresenter::class);
    $values = $presenter->values($run, $row, null, $presenter->optionLabels($run, collect([$row])));

    expect($values[$brand->code])->toBe('Acme Tools')
        ->and($values[$colors->code])->toBe('Deep Red, Navy Blue')
        ->and($values['name'])->toBe('zq_acme');
});
