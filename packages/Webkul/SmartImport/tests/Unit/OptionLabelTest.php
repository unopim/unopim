<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Measurement\Repositories\AttributeMeasurementRepository;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\FieldNormaliser;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Media\MediaStores;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\ConvertedRow;
use Webkul\SmartImport\Recipe\Recipe;
use Webkul\SmartImport\Services\RunPresenter;

it('shows the label of a chosen option in the products preview, not its code', function (): void {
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

it('tells a single choice holding several known options from an unknown option', function (string $value, string $code): void {
    $tone = Attribute::factory()->create(['code' => 'zq_tone', 'type' => 'select', 'value_per_locale' => 0, 'value_per_channel' => 0]);

    foreach (['Red', 'Black'] as $label) {
        AttributeOption::query()->create(['attribute_id' => $tone->id, 'code' => 'zq_'.strtolower($label), 'en_US' => ['label' => $label]]);
    }

    $catalog = Mockery::mock(Catalog::class, [
        resolve(AttributeFamilyRepository::class),
        resolve(ChannelRepository::class),
        resolve(AttributeMeasurementRepository::class),
        resolve(MediaStores::class),
    ])->makePartial();
    $catalog->shouldReceive('attributes')->andReturn(['zq_tone' => $tone]);
    $this->instance(Catalog::class, $catalog);

    $recipe = new Recipe(targets: [], defaults: ['family' => 'default', 'locale' => 'en_US', 'channel' => 'default']);
    $row = app(FieldNormaliser::class)->normalise($recipe, new ConvertedRow(2, [['to' => 'zq_tone', 'value' => $value]]));

    expect($row->problems)->toBe([['code' => $code, 'column' => 'zq_tone', 'value' => $value]]);
})->with([
    'several known options'   => ['Red, Black', 'several_options'],
    'split by a pipe'         => ['Red|Black', 'several_options'],
    'one of them unknown'     => ['Red, Purple', 'unknown_option'],
    'a single unknown option' => ['Purple', 'unknown_option'],
]);

it('binds option and category candidates to the names in the batch', function (): void {
    $tone = Attribute::factory()->create(['type' => 'select']);
    AttributeOption::query()->create(['attribute_id' => $tone->id, 'code' => 'purple', 'en_US' => ['label' => 'Deep Purple']]);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->bindings;
    });
    $catalog = app(Catalog::class);
    expect($catalog->optionCode($tone, 'Deep Purple'))->toBe('purple');
    $catalog->categoryCode('Root > Test leaf');

    expect(collect($queries)->flatten()->all())->toContain('deep purple', 'test leaf');
});
