<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Enums\VariantLevel;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAttribute;
use Webkul\Product\Models\VariantStructureAxis;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Attribute codes are randomly suffixed throughout: this suite runs against a live,
 * seeded database that already owns "color", "size" and "swatch".
 */
uses(DatabaseTransactions::class);

it('materializes configurable → variant_group → simple and resolves the chain', function () {
    $colorCode = 'color_'.Str::random(8);
    $sizeCode = 'size_'.Str::random(8);
    $swatchCode = 'swatch_'.Str::random(8);

    $color = Attribute::factory()->withOptionCodes(['red', 'green', 'pink'])->create(['code' => $colorCode, 'type' => 'select']);
    $size = Attribute::factory()->withOptionCodes(['s'])->create(['code' => $sizeCode, 'type' => 'select']);
    $swatch = Attribute::factory()->create(['code' => $swatchCode, 'type' => 'text']);

    $family = AttributeFamily::factory()->create();

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'bp_'.Str::random(8),
        'name'                => 'BP',
        'levels'              => 2,
    ]);
    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $color->id, 'level' => 'level_1', 'position' => 0],
        ['variant_structure_id' => $structure->id, 'attribute_id' => $size->id, 'level' => 'level_2', 'position' => 0],
    ]);
    VariantStructureAttribute::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $swatch->id, 'level' => VariantLevel::SubParent->value],
    ]);

    $configurable = app(ProductRepository::class)->create([
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'sku'                  => 'TEE-'.Str::random(8),
        'variant_structure_id' => $structure->id,
        'super_attributes'     => [$colorCode, $sizeCode],
    ]);
    $configurable->values = ['common' => ['fixture_brand' => 'Acme', 'sku' => $configurable->sku]];
    $configurable->save();

    $type = $configurable->getTypeInstance();

    $group = $type->createVariantGroup($configurable, [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => 'red',
        'group_values'      => [$swatchCode => 'red.png'],
        'sku'               => $configurable->sku.'-RED',
    ]);

    expect($group->type)->toBe(ProductType::VariantGroup->value)
        ->and($group->parent_id)->toBe($configurable->id)
        ->and($group->values['common'])->toMatchArray([$colorCode => 'red', $swatchCode => 'red.png']);

    $variant = $type->createVariant($configurable, $configurable->super_attributes, [
        'parent_id' => $group->id,
        'sku'       => $configurable->sku.'-RED-S',
        'values'    => ['common' => [$sizeCode => 's']],
    ]);

    expect($variant->parent_id)->toBe($group->id);

    $resolved = app(VariantValueResolver::class)->resolve($variant->refresh());

    expect($resolved['common'])->toMatchArray([
        'fixture_brand'     => 'Acme',
        $swatchCode         => 'red.png',
        $sizeCode           => 's',
    ]);
});

it('rejects an ancestor-owned field change through updateVariant() bulk path', function () {
    $colorCode = 'color_'.Str::random(8);
    $sizeCode = 'size_'.Str::random(8);

    $color = Attribute::factory()->withOptionCodes(['red', 'green', 'pink'])->create(['code' => $colorCode, 'type' => 'select']);
    $size = Attribute::factory()->withOptionCodes(['s'])->create(['code' => $sizeCode, 'type' => 'select']);

    $family = AttributeFamily::factory()->create();

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'bp_'.Str::random(8),
        'name'                => 'BP',
        'levels'              => 2,
    ]);
    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $color->id, 'level' => 'level_1', 'position' => 0],
        ['variant_structure_id' => $structure->id, 'attribute_id' => $size->id, 'level' => 'level_2', 'position' => 0],
    ]);

    $configurable = app(ProductRepository::class)->create([
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'sku'                  => 'TEE-'.Str::random(8),
        'variant_structure_id' => $structure->id,
        'super_attributes'     => [$colorCode, $sizeCode],
    ]);

    $type = $configurable->getTypeInstance();

    $group = $type->createVariantGroup($configurable, [
        'sku'               => $configurable->sku.'-RED',
        'group_axis_code'   => $colorCode,
        'group_axis_option' => 'red',
    ]);

    $variant = $type->createVariant($configurable, $configurable->super_attributes, [
        'parent_id' => $group->id,
        'sku'       => $configurable->sku.'-RED-S',
        'values'    => ['common' => [$sizeCode => 's']],
    ]);

    expect(fn () => $type->updateVariant([
        'sku'              => $variant->sku,
        'super_attributes' => $configurable->super_attributes,
        'values'           => ['common' => [$colorCode => 'green']],
    ], $variant->id))->toThrow(ValidationException::class);
});

it('allows an own-axis rename through updateVariantGroupValues() with no collision', function () {
    $colorCode = 'color_'.Str::random(8);

    $color = Attribute::factory()->withOptionCodes(['red', 'green', 'pink'])->create(['code' => $colorCode, 'type' => 'select']);

    $family = AttributeFamily::factory()->create();

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'bp_'.Str::random(8),
        'name'                => 'BP',
        'levels'              => 2,
    ]);
    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $color->id, 'level' => 'level_1', 'position' => 0],
    ]);

    $configurable = app(ProductRepository::class)->create([
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'sku'                  => 'TEE-'.Str::random(8),
        'variant_structure_id' => $structure->id,
        'super_attributes'     => [$colorCode],
    ]);

    $type = $configurable->getTypeInstance();

    $group = $type->createVariantGroup($configurable, [
        'sku'               => $configurable->sku.'-RED',
        'group_axis_code'   => $colorCode,
        'group_axis_option' => 'red',
    ]);

    $type->updateVariantGroupValues($group, $colorCode, [
        'group_axis_option' => 'green',
        'group_values'      => [],
    ]);

    expect($group->fresh()->values['common'][$colorCode])->toBe('green');
});

it('rejects an own-axis rename through updateVariantGroupValues() that collides with a sibling', function () {
    $colorCode = 'color_'.Str::random(8);

    $color = Attribute::factory()->withOptionCodes(['red', 'green', 'pink'])->create(['code' => $colorCode, 'type' => 'select']);

    $family = AttributeFamily::factory()->create();

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'bp_'.Str::random(8),
        'name'                => 'BP',
        'levels'              => 2,
    ]);
    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $color->id, 'level' => 'level_1', 'position' => 0],
    ]);

    $configurable = app(ProductRepository::class)->create([
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'sku'                  => 'TEE-'.Str::random(8),
        'variant_structure_id' => $structure->id,
        'super_attributes'     => [$colorCode],
    ]);

    $type = $configurable->getTypeInstance();

    $red = $type->createVariantGroup($configurable, [
        'sku'               => $configurable->sku.'-RED',
        'group_axis_code'   => $colorCode,
        'group_axis_option' => 'red',
    ]);
    $type->createVariantGroup($configurable, [
        'sku'               => $configurable->sku.'-PINK',
        'group_axis_code'   => $colorCode,
        'group_axis_option' => 'pink',
    ]);

    expect(fn () => $type->updateVariantGroupValues($red, $colorCode, [
        'group_axis_option' => 'pink',
        'group_values'      => [],
    ]))->toThrow(ValidationException::class);
});

it('fails loudly when a legacy 1-level createVariant call omits a required axis', function () {
    $colorCode = 'color_'.Str::random(8);
    $sizeCode = 'size_'.Str::random(8);

    Attribute::factory()->withOptionCodes(['red', 'green', 'pink'])->create(['code' => $colorCode, 'type' => 'select']);
    Attribute::factory()->withOptionCodes(['s'])->create(['code' => $sizeCode, 'type' => 'select']);

    $family = AttributeFamily::factory()->create();

    $configurable = app(ProductRepository::class)->create([
        'type'                => ProductType::Configurable->value,
        'attribute_family_id' => $family->id,
        'sku'                 => 'TEE-'.Str::random(8),
        'super_attributes'    => [$colorCode, $sizeCode],
    ]);

    $type = $configurable->getTypeInstance();

    expect(fn () => $type->createVariant($configurable, $configurable->super_attributes, [
        'sku'    => $configurable->sku.'-RED',
        'values' => ['common' => [$colorCode => 'red']],
    ]))->toThrow(ErrorException::class);
});
