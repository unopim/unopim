<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

uses(DatabaseTransactions::class);

it('scopes variant uniqueness by type when a type is given', function () {
    $parent = Product::factory()->configurable()->create();
    $axis = Attribute::factory()->withOptionCodes(['red'])->create(['type' => 'select']);

    $group = Product::factory()->create([
        'parent_id' => $parent->id,
        'type'      => ProductType::VariantGroup->value,
        'sku'       => 'group-red',
    ]);
    $group->values = ['common' => [$axis->code => 'red', 'sku' => 'group-red']];
    $group->save();

    $simple = Product::factory()->create([
        'parent_id' => $parent->id,
        'type'      => ProductType::Simple->value,
        'sku'       => 'simple-red',
    ]);
    $simple->values = ['common' => [$axis->code => 'red', 'sku' => 'simple-red']];
    $simple->save();

    $repository = app(ProductRepository::class);

    expect($repository->isUniqueVariantForProduct($parent->id, [$axis->code => 'red'], null, '', ProductType::VariantGroup->value))
        ->toBeFalse()
        ->and($repository->isUniqueVariantForProduct($parent->id, [$axis->code => 'red'], null, '', ProductType::Configurable->value))
        ->toBeTrue();
});
