<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Admin\Http\Controllers\Catalog\ProductController;
use Webkul\Attribute\Contracts\Attribute as AttributeContract;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\Product\Contracts\DisplayImageSource;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAxis;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\User\Models\Admin;

uses(DatabaseTransactions::class);

/**
 * Builds a fresh 2-level (color/size) configurable + variant structure,
 * globally-unique/randomly-suffixed since this suite runs against a
 * live/seeded DB (attributes.code is globally unique). Mirrors the helper in
 * ProductVariantNodeCreateTest.php, plus grows the `size` attribute's option
 * pool so pagination/search scenarios have enough distinct axis values.
 */
function makeConfigurableForVariantChildren(int $extraSizeOptions = 0): array
{
    $colorCode = 'color_'.Str::random(8);
    $sizeCode = 'size_'.Str::random(8);

    $color = Attribute::factory()->create(['code' => $colorCode, 'type' => 'select']);
    $size = Attribute::factory()->create(['code' => $sizeCode, 'type' => 'select']);

    if ($extraSizeOptions > 0) {
        AttributeOption::factory()->count($extraSizeOptions)->create(['attribute_id' => $size->id]);
    }

    $family = AttributeFamily::factory()->create(['code' => 'fam_'.Str::random(8)]);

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

    return [$configurable, $color, $size, $colorCode, $sizeCode];
}

it('lists a configurable\'s direct variant_group children with axis label, sku and redirect_url', function () {
    [$configurable, $color, , $colorCode] = makeConfigurableForVariantChildren();

    $redOptionCode = $color->options->first()->code;

    $color->options->first()->translateOrNew('en_US')->label = 'Fire Red';
    $color->options->first()->save();

    $group = $configurable->getTypeInstance()->createVariantGroup($configurable, [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $redOptionCode,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-'.$redOptionCode,
    ]);

    $admin = Admin::factory()->create();

    $response = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'axis' => $colorCode,
        ]))
        ->assertOk();

    $options = $response->json('options');

    expect($options)->toHaveCount(1)
        ->and($options[0]['id'])->toBe($group->id)
        ->and($options[0]['axisValues'])->toBe([$colorCode => 'Fire Red'])
        ->and($options[0]['label'])->toBe('Fire Red')
        ->and($options[0]['sku'])->toBe($group->sku)
        ->and($options[0]['redirect_url'])->toBe(route('admin.catalog.products.edit', $group->id));

    $response->assertJsonPath('page', 1)
        ->assertJsonPath('lastPage', 1)
        ->assertJsonPath('total', 1);
});

it('lists a variant_group\'s direct simple children when parent_id is passed', function () {
    [$configurable, $color, $size, $colorCode, $sizeCode] = makeConfigurableForVariantChildren();

    $redOptionCode = $color->options->first()->code;
    $sizeOptionCode = $size->options->first()->code;

    $type = $configurable->getTypeInstance();

    $group = $type->createVariantGroup($configurable, [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $redOptionCode,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-'.$redOptionCode,
    ]);

    $leaf = $type->createVariant($configurable, $configurable->super_attributes, [
        'parent_id' => $group->id,
        'sku'       => $configurable->sku.'-'.$redOptionCode.'-'.$sizeOptionCode,
        'values'    => ['common' => [$sizeCode => $sizeOptionCode]],
    ]);

    $admin = Admin::factory()->create();

    $response = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'parent_id' => $group->id,
            'axis'      => $sizeCode,
        ]))
        ->assertOk();

    $options = $response->json('options');

    expect($options)->toHaveCount(1)
        ->and($options[0]['id'])->toBe($leaf->id)
        ->and($options[0]['axisValues'])->toHaveKey($sizeCode)
        ->and($options[0]['sku'])->toBe($leaf->sku);
});

it('shows the configurable\'s inherited image on a variant_group child with none of its own', function (): void {
    [$configurable, $color, , $colorCode] = makeConfigurableForVariantChildren();

    Storage::fake('public');

    $imageAttribute = Attribute::factory()->create(['code' => 'image_'.Str::random(8), 'type' => 'image']);

    $family = $configurable->attribute_family;
    $family->factory()->linkAttributeGroupToFamily($family);
    $family->refresh();
    $family->factory()->linkAttributesToFamily($family, $imageAttribute);

    $configurable->values = array_merge($configurable->values ?? [], [
        'common' => array_merge($configurable->values['common'] ?? [], [$imageAttribute->code => 'product/configurable/image.jpg']),
    ]);
    $configurable->save();

    $redOptionCode = $color->options->first()->code;

    $group = $configurable->getTypeInstance()->createVariantGroup($configurable->refresh(), [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $redOptionCode,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-'.$redOptionCode,
    ]);

    $admin = Admin::factory()->create();

    $response = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'axis' => $colorCode,
        ]))
        ->assertOk();

    $options = $response->json('options');

    expect($options)->toHaveCount(1)
        ->and($options[0]['id'])->toBe($group->id)
        ->and($options[0]['image'])->toBe(Storage::url('product/configurable/image.jpg'));
});

it('routes the variant list and the variant tree images through the bound display image resolver', function (): void {
    [$configurable, $color, , $colorCode, $sizeCode] = makeConfigurableForVariantChildren();

    $source = new class implements DisplayImageSource
    {
        public function url(AttributeContract $attribute, mixed $value): ?string
        {
            return 'https://dam.example.test/assets/'.$value;
        }
    };

    app()->instance($source::class, $source);

    config(['product_display_image' => ['asset' => ['source' => $source::class, 'sort' => 10]]]);

    $asset = Attribute::factory()->create(['code' => 'asset_'.Str::lower(Str::random(8)), 'type' => 'text']);
    $asset->forceFill(['type' => 'asset'])->saveQuietly();

    $family = $configurable->attribute_family;
    $family->factory()->linkAttributeGroupToFamily($family);
    $family->refresh();
    $family->factory()->linkAttributesToFamily($family, $asset);

    $configurable->values = array_merge($configurable->values ?? [], [
        'common' => array_merge($configurable->values['common'] ?? [], [$asset->code => '42']),
    ]);
    $configurable->save();

    $group = $configurable->getTypeInstance()->createVariantGroup($configurable->refresh(), [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $color->options->first()->code,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-'.$color->options->first()->code,
    ]);

    $response = $this->actingAs(Admin::factory()->create(), 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query(['axis' => $colorCode]))
        ->assertOk();

    expect($response->json('options.0.image'))->toBe('https://dam.example.test/assets/42');

    $nodes = (new ReflectionMethod(ProductController::class, 'buildVariantNodeAncestry'))
        ->invoke(app(ProductController::class), $configurable, $group->refresh(), [$colorCode, $sizeCode]);

    expect($nodes[(string) $group->id]['image'])->toBe('https://dam.example.test/assets/42');
});

it('paginates children according to page/perPage', function () {
    [$configurable, , $size, , $sizeCode] = makeConfigurableForVariantChildren(extraSizeOptions: 5);

    $type = $configurable->getTypeInstance();

    $group = $type->createVariantGroup($configurable, [
        'group_axis_code'   => null,
        'group_axis_option' => null,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-group',
    ]);

    $optionCodes = $size->options()->orderBy('id')->pluck('code')->all();

    expect(count($optionCodes))->toBeGreaterThanOrEqual(5);

    $leafIds = [];

    foreach (array_slice($optionCodes, 0, 5) as $optionCode) {
        $leaf = $type->createVariant($configurable, $configurable->super_attributes, [
            'parent_id' => $group->id,
            'sku'       => $configurable->sku.'-'.$optionCode,
            'values'    => ['common' => [$sizeCode => $optionCode]],
        ]);

        $leafIds[] = $leaf->id;
    }

    $admin = Admin::factory()->create();

    $firstPage = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'parent_id' => $group->id,
            'axis'      => $sizeCode,
            'page'      => 1,
            'perPage'   => 2,
        ]))
        ->assertOk();

    $firstPage->assertJsonPath('page', 1)
        ->assertJsonPath('lastPage', 3)
        ->assertJsonPath('total', 5);

    expect($firstPage->json('options'))->toHaveCount(2)
        ->and(collect($firstPage->json('options'))->pluck('id')->all())->toBe(array_slice($leafIds, 0, 2));

    $secondPage = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'parent_id' => $group->id,
            'axis'      => $sizeCode,
            'page'      => 2,
            'perPage'   => 2,
        ]))
        ->assertOk();

    $secondPage->assertJsonPath('page', 2)
        ->assertJsonPath('lastPage', 3);

    expect(collect($secondPage->json('options'))->pluck('id')->all())->toBe(array_slice($leafIds, 2, 2));
});

it('filters children by axis option label or sku via the query parameter', function () {
    [$configurable, , $size, , $sizeCode] = makeConfigurableForVariantChildren();

    $type = $configurable->getTypeInstance();

    $group = $type->createVariantGroup($configurable, [
        'group_axis_code'   => null,
        'group_axis_option' => null,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-group',
    ]);

    $smallOption = $size->options[0];
    $mediumOption = $size->options[1];

    $smallOption->translateOrNew('en_US')->label = 'Crimson Tint';
    $smallOption->save();

    $mediumOption->translateOrNew('en_US')->label = 'Azure Tint';
    $mediumOption->save();

    $labelMatchLeaf = $type->createVariant($configurable, $configurable->super_attributes, [
        'parent_id' => $group->id,
        'sku'       => $configurable->sku.'-leaf-one',
        'values'    => ['common' => [$sizeCode => $smallOption->code]],
    ]);

    $skuMatchLeaf = $type->createVariant($configurable, $configurable->super_attributes, [
        'parent_id' => $group->id,
        'sku'       => $configurable->sku.'-uniquesku123',
        'values'    => ['common' => [$sizeCode => $mediumOption->code]],
    ]);

    $admin = Admin::factory()->create();

    $byLabel = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'parent_id' => $group->id,
            'axis'      => $sizeCode,
            'query'     => 'Crimson',
        ]))
        ->assertOk();

    expect($byLabel->json('options'))->toHaveCount(1)
        ->and($byLabel->json('options')[0]['id'])->toBe($labelMatchLeaf->id);

    $bySku = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'parent_id' => $group->id,
            'axis'      => $sizeCode,
            'query'     => 'uniquesku123',
        ]))
        ->assertOk();

    expect($bySku->json('options'))->toHaveCount(1)
        ->and($bySku->json('options')[0]['id'])->toBe($skuMatchLeaf->id);
});

it('rejects a parent_id outside the configurable subtree', function () {
    [$configurable, , , , $sizeCode] = makeConfigurableForVariantChildren();

    [$otherConfigurable] = makeConfigurableForVariantChildren();

    $foreignGroup = $otherConfigurable->getTypeInstance()->createVariantGroup($otherConfigurable, [
        'group_axis_code'   => null,
        'group_axis_option' => null,
        'group_values'      => [],
        'sku'               => $otherConfigurable->sku.'-group',
    ]);

    $admin = Admin::factory()->create();

    $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'parent_id' => $foreignGroup->id,
            'axis'      => $sizeCode,
        ]))
        ->assertNotFound();
});

it('rejects an axis code that is not part of the configurable variant structure', function () {
    [$configurable] = makeConfigurableForVariantChildren();

    $foreignAxisCode = 'not_an_axis_'.Str::random(8);

    $admin = Admin::factory()->create();

    $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'axis' => $foreignAxisCode,
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('axis');
});

it('404s for a non-configurable product', function () {
    $simple = Product::factory()->simple()->create();

    $admin = Admin::factory()->create();

    $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $simple->id).'?'.http_build_query([
            'axis' => 'whatever',
        ]))
        ->assertNotFound();
});

it('reports variant complete/total for a group child and completeness for a leaf child', function () {
    [$configurable, $color, $size, $colorCode, $sizeCode] = makeConfigurableForVariantChildren();

    $redOptionCode = $color->options->first()->code;
    $sizeOptionCode = $size->options->first()->code;

    $type = $configurable->getTypeInstance();

    $group = $type->createVariantGroup($configurable, [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $redOptionCode,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-'.$redOptionCode,
    ]);

    $leaf = $type->createVariant($configurable, $configurable->super_attributes, [
        'parent_id' => $group->id,
        'sku'       => $configurable->sku.'-'.$redOptionCode.'-'.$sizeOptionCode,
        'values'    => ['common' => [$sizeCode => $sizeOptionCode]],
    ]);

    $channel = core()->getRequestedChannel();
    $locale = core()->getRequestedLocale();

    DB::table('product_completeness')->insert([
        'product_id'    => $leaf->id,
        'channel_id'    => $channel->id,
        'locale_id'     => $locale->id,
        'score'         => 100,
        'missing_count' => 0,
    ]);

    $admin = Admin::factory()->create();

    $groupOption = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'axis' => $colorCode,
        ]))
        ->assertOk()
        ->json('options.0');

    expect($groupOption['id'])->toBe($group->id)
        ->and($groupOption['completeness'])->toBeNull()
        ->and($groupOption['variantTotal'])->toBe(1)
        ->and($groupOption['variantComplete'])->toBe(1)
        ->and($groupOption)->toHaveKey('image')
        ->and($groupOption['image'])->toBeNull();

    $leafOption = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'parent_id' => $group->id,
            'axis'      => $sizeCode,
        ]))
        ->assertOk()
        ->json('options.0');

    expect($leafOption['id'])->toBe($leaf->id)
        ->and($leafOption['completeness'])->toBe(100)
        ->and($leafOption['variantTotal'])->toBeNull()
        ->and($leafOption['variantComplete'])->toBeNull();
});

it('reports a zero variant fraction for a group with no leaves', function () {
    [$configurable, $color, , $colorCode] = makeConfigurableForVariantChildren();

    $redOptionCode = $color->options->first()->code;

    $configurable->getTypeInstance()->createVariantGroup($configurable, [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $redOptionCode,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-'.$redOptionCode,
    ]);

    $admin = Admin::factory()->create();

    $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'axis' => $colorCode,
        ]))
        ->assertOk()
        ->assertJsonPath('options.0.completeness', null)
        ->assertJsonPath('options.0.variantTotal', 0)
        ->assertJsonPath('options.0.variantComplete', 0);
});

it('shows a group child image picked the same way as the edit page header, gallery included', function (): void {
    [$configurable, $color, , $colorCode] = makeConfigurableForVariantChildren();

    $gallery = Attribute::factory()->create(['code' => 'gal_'.Str::random(8), 'type' => 'gallery', 'value_per_locale' => 0, 'value_per_channel' => 0]);

    AttributeFamily::factory()->linkAttributeGroupToFamily($configurable->attribute_family);
    AttributeFamily::factory()->linkAttributesToFamily($configurable->attribute_family, collect([$gallery]));

    $optionCode = $color->options->first()->code;

    $group = $configurable->getTypeInstance()->createVariantGroup($configurable, [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $optionCode,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-'.$optionCode,
    ]);

    $group->values = array_replace_recursive($group->values ?? [], ['common' => [$gallery->code => ['product/children/gallery.png']]]);
    $group->save();

    $options = $this->actingAs(Admin::factory()->create(), 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query(['axis' => $colorCode]))
        ->assertOk()
        ->json('options');

    expect($options[0]['image'])->toBe(Storage::url('product/children/gallery.png'));
});

it('filters by node_id and returns updated axisFix and axisLabels after an axis option changes', function () {
    [$configurable, $color, , $colorCode] = makeConfigurableForVariantChildren();

    $firstOption = $color->options[0];
    $secondOption = $color->options[1];

    $firstOption->translateOrNew('en_US')->label = 'Black';
    $firstOption->save();

    $secondOption->translateOrNew('en_US')->label = 'Midnight Blue';
    $secondOption->save();

    $firstGroup = $configurable->getTypeInstance()->createVariantGroup($configurable, [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $firstOption->code,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-'.$firstOption->code,
    ]);

    $values = $firstGroup->values ?? [];
    $values['common'][$colorCode] = $secondOption->code;
    $firstGroup->values = $values;
    $firstGroup->save();

    $configurable->getTypeInstance()->createVariantGroup($configurable, [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $firstOption->code,
        'group_values'      => [],
        'sku'               => $configurable->sku.'-sibling',
    ]);

    $admin = Admin::factory()->create();

    $options = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id).'?'.http_build_query([
            'node_id' => $firstGroup->id,
        ]))
        ->assertOk()
        ->json('options');

    expect($options)->toHaveCount(1)
        ->and($options[0]['id'])->toBe($firstGroup->id)
        ->and($options[0]['label'])->toBe('Midnight Blue')
        ->and($options[0]['axisFix'])->toBe([$colorCode => $secondOption->code])
        ->and($options[0]['axisLabels'])->toBe([$colorCode => [$secondOption->code => 'Midnight Blue']]);
});

it('keeps distinct labels for the zero option shared by two axes', function (): void {
    [$configurable, $color, $size, $colorCode, $sizeCode] = makeConfigurableForVariantChildren();

    VariantStructureAxis::where('variant_structure_id', $configurable->variant_structure_id)
        ->where('attribute_id', $size->id)
        ->update(['level' => 'level_1', 'position' => 1]);

    foreach ([[$color, 'Black'], [$size, 'Small']] as [$attribute, $label]) {
        $option = $attribute->options->first();
        $option->code = '0';
        $option->translateOrNew('en_US')->label = $label;
        $option->save();
    }

    $configurable->getTypeInstance()->createVariantGroup($configurable, [
        'group_values' => [$colorCode => '0', $sizeCode => '0'],
        'sku'          => $configurable->sku.'-zero',
    ]);

    $item = $this->actingAs(Admin::factory()->create(), 'admin')
        ->getJson(route('admin.catalog.products.variant_children', $configurable->id))
        ->assertOk()
        ->json('options.0');

    expect($item['axisFix'])->toBe([$colorCode => '0', $sizeCode => '0'])
        ->and($item['axisLabels'])->toBe([$colorCode => ['0' => 'Black'], $sizeCode => ['0' => 'Small']])
        ->and($item['label'])->toBe('Black, Small');
});
