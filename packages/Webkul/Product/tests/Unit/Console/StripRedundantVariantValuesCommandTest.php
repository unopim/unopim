<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Product\Models\Product;

uses(DatabaseTransactions::class);

it('strips redundant duplicated values but keeps genuine overrides', function () {
    $parent = Product::factory()->configurable()->withConfigurableAttributes()->create([
        'values' => ['common' => ['fixture_brand' => 'Nike', 'fixture_material' => 'Cotton']],
    ]);

    $super = $parent->super_attributes->first();
    $option = optional($super->options->first())->code;

    expect($option)->not->toBeNull();

    $variant = Product::factory()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => [
            $super->code                 => $option,
            'sku'                        => $parent->sku.'-S',
            'fixture_brand'              => 'Nike',
            'fixture_material'           => 'Wool',
        ]],
    ]);

    $this->artisan('unopim:variants:strip-redundant', ['--apply' => true])->assertSuccessful();

    $variant->refresh();

    expect($variant->values['common'])->not->toHaveKey('fixture_brand')
        ->and($variant->values['common']['fixture_material'])->toBe('Wool')
        ->and($variant->values['common'])->toHaveKey('sku')
        ->and($variant->values['common'][$super->code])->toBe($option);

    expect($variant->resolvedValues()['common']['fixture_brand'])->toBe('Nike');
});

it('dry-run reports without deleting', function () {
    $parent = Product::factory()->configurable()->withConfigurableAttributes()->create([
        'values' => ['common' => ['fixture_brand' => 'Nike']],
    ]);

    $super = $parent->super_attributes->first();
    $option = optional($super->options->first())->code;

    $variant = Product::factory()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => [$super->code => $option, 'sku' => $parent->sku.'-S', 'fixture_brand' => 'Nike']],
    ]);

    $this->artisan('unopim:variants:strip-redundant')->assertSuccessful();

    $variant->refresh();

    expect($variant->values['common'])->toHaveKey('fixture_brand');
});
