<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Models\Product;

uses(DatabaseTransactions::class);

it('does not copy non-axis parent values into a newly created variant', function () {
    $parent = Product::factory()->configurable()->withConfigurableAttributes()->create([
        'values' => ['common' => ['fixture_brand' => 'Nike', 'fixture_material' => 'Cotton']],
    ]);

    $superAttribute = $parent->super_attributes->first();

    expect($superAttribute)->not->toBeNull();

    $optionCode = optional($superAttribute->options->first())->code;

    expect($optionCode)->not->toBeNull();

    $variant = $parent->getTypeInstance()->createVariant(
        $parent,
        $parent->super_attributes,
        [
            'sku'    => $parent->sku.'-V1',
            'values' => ['common' => [$superAttribute->code => $optionCode]],
        ]
    );

    expect($variant->values['common'])->not->toHaveKey('fixture_brand')
        ->and($variant->values['common'])->not->toHaveKey('fixture_material')
        ->and($variant->values['common'])->toHaveKey('sku')
        ->and($variant->values['common'][$superAttribute->code])->toBe($optionCode);

    $resolved = app(VariantValueResolver::class)->resolve($variant->refresh());

    expect($resolved['common']['fixture_brand'])->toBe('Nike')
        ->and($resolved['common']['fixture_material'])->toBe('Cotton');
});
