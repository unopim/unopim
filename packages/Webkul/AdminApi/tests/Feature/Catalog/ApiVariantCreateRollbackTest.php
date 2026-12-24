<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAxis;
use Webkul\Product\Repositories\ProductAssociationRepository;
use Webkul\Product\Repositories\ProductRepository;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->headers = $this->getAuthenticationHeaders();
});

/**
 * Build a two-level tree and return its family, axes and the colour variant group.
 *
 * @return array{0: AttributeFamily, 1: Attribute, 2: Attribute, 3: Product}
 */
function apiVariantRollbackGroup(string $prefix): array
{
    $family = AttributeFamily::factory()->create();
    $color = Attribute::factory()->create(['code' => $prefix.'_color_'.uniqid(), 'type' => 'select']);
    $size = Attribute::factory()->create(['code' => $prefix.'_size_'.uniqid(), 'type' => 'select']);

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id, 'code' => $prefix.'_structure_'.uniqid(), 'levels' => 2,
    ]);

    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $color->id, 'level' => 'level_1', 'position' => 0],
        ['variant_structure_id' => $structure->id, 'attribute_id' => $size->id, 'level' => 'level_2', 'position' => 0],
    ]);

    $configurable = app(ProductRepository::class)->create([
        'sku'                  => $prefix.'-config-'.uniqid(),
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'variant_structure_id' => $structure->id,
    ]);

    $group = $configurable->getTypeInstance()->createVariantGroup($configurable, [
        'sku' => $prefix.'-group', 'group_axis_code' => $color->code, 'group_axis_option' => $color->options->first()->code,
    ]);

    return [$family, $color, $size, $group];
}

/**
 * Build a leaf create payload for the given group, optionally overriding the group-owned colour.
 *
 * @param  array<string, string>  $extraCommon
 * @return array<string, mixed>
 */
function apiVariantRollbackPayload(string $sku, AttributeFamily $family, Product $group, Attribute $size, array $extraCommon = []): array
{
    return [
        'parent'  => $group->sku,
        'family'  => $family->code,
        'values'  => ['common' => array_merge(['sku' => $sku], $extraCommon)],
        'variant' => ['attributes' => [$size->code => $size->options->first()->code]],
    ];
}

/**
 * Record the SKU of every product announced through the create-after event.
 *
 * @return ArrayObject<int, string>
 */
function apiVariantRollbackAnnouncedSkus(): ArrayObject
{
    $announced = new ArrayObject;

    Event::listen('catalog.product.create.after', function (Product $product) use ($announced): void {
        $announced[] = $product->sku;
    });

    return $announced;
}

it('rejects a leaf that changes the group-owned axis without saving the leaf', function (): void {
    [$family, $color, $size, $group] = apiVariantRollbackGroup('vrb_reject');

    $payload = apiVariantRollbackPayload('vrb-reject-leaf', $family, $group, $size, [$color->code => $color->options->last()->code]);

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), $payload)
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['immutable']]);

    $this->assertDatabaseMissing('products', ['sku' => 'vrb-reject-leaf']);
});

it('creates the leaf when the rejected request is retried without the group-owned axis', function (): void {
    [$family, $color, $size, $group] = apiVariantRollbackGroup('vrb_retry');

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), apiVariantRollbackPayload('vrb-retry-leaf', $family, $group, $size, [$color->code => $color->options->last()->code]))
        ->assertStatus(422);

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), apiVariantRollbackPayload('vrb-retry-leaf', $family, $group, $size))
        ->assertCreated();

    $leaf = Product::where('sku', 'vrb-retry-leaf')->first();

    expect($leaf)->not->toBeNull()
        ->and($leaf->parent_id)->toBe($group->id)
        ->and($leaf->values['common'][$size->code])->toBe($size->options->first()->code);
});

it('does not announce a leaf whose create was rejected', function (): void {
    [$family, $color, $size, $group] = apiVariantRollbackGroup('vrb_silent');

    $announced = apiVariantRollbackAnnouncedSkus();

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), apiVariantRollbackPayload('vrb-silent-leaf', $family, $group, $size, [$color->code => $color->options->last()->code]))
        ->assertStatus(422);

    expect($announced->getArrayCopy())->not->toContain('vrb-silent-leaf');
});

it('announces a leaf once its create succeeds', function (): void {
    [$family, , $size, $group] = apiVariantRollbackGroup('vrb_announce');

    $announced = apiVariantRollbackAnnouncedSkus();

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), apiVariantRollbackPayload('vrb-announce-leaf', $family, $group, $size))
        ->assertCreated();

    expect($announced->getArrayCopy())->toContain('vrb-announce-leaf');
});

it('keeps the group-owned axis value when the leaf repeats it unchanged', function (): void {
    [$family, $color, $size, $group] = apiVariantRollbackGroup('vrb_same');

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), apiVariantRollbackPayload('vrb-same-leaf', $family, $group, $size, [$color->code => $color->options->first()->code]))
        ->assertCreated();

    expect(Product::where('sku', 'vrb-same-leaf')->exists())->toBeTrue();
});

/**
 * Return the first two configurable attributes of the family, used as the variant axes.
 *
 * @return array{0: Attribute, 1: Attribute}
 */
function apiVariantRollbackConfigurableAxes(AttributeFamily $family): array
{
    $configurableAttributes = $family->getConfigurableAttributes();

    return [$configurableAttributes->first(), $configurableAttributes->skip(1)->first()];
}

/**
 * Build a configurable create payload with one variant that uses the given SKU.
 *
 * @return array<string, mixed>
 */
function apiVariantRollbackConfigurablePayload(AttributeFamily $family, string $parentSku, string $variantSku): array
{
    [$first, $second] = apiVariantRollbackConfigurableAxes($family);

    return [
        'status'           => true,
        'parent'           => null,
        'family'           => $family->code,
        'additional'       => null,
        'values'           => ['common' => ['sku' => $parentSku]],
        'super_attributes' => [$first->code, $second->code],
        'variants'         => [[
            'sku'        => $variantSku,
            'attributes' => [$first->code => $first->options->first()->code, $second->code => $second->options->first()->code],
        ]],
    ];
}

/**
 * Return the family the configurable create tests build on.
 */
function apiVariantRollbackConfigurableFamily(): AttributeFamily
{
    return AttributeFamily::where('code', 'default')->first()
        ?? AttributeFamily::factory()->withMinimalAttributesForProductTypes()->create();
}

it('announces a simple product without a parent exactly once after its create succeeds', function (): void {
    $announced = apiVariantRollbackAnnouncedSkus();

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), [
            'family' => AttributeFamily::first()->code,
            'values' => ['common' => ['sku' => 'vrb-plain-simple']],
        ])
        ->assertCreated();

    $this->assertDatabaseHas('products', ['sku' => 'vrb-plain-simple', 'parent_id' => null]);

    expect(array_count_values($announced->getArrayCopy())['vrb-plain-simple'] ?? 0)->toBe(1);
});

it('rolls back a configurable product whose variant cannot be created', function (): void {
    Product::factory()->simple()->create(['sku' => 'vrb-taken-variant', 'values' => ['common' => ['sku' => 'vrb-taken-variant']]]);

    $announced = apiVariantRollbackAnnouncedSkus();

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.configurable_products.store'), apiVariantRollbackConfigurablePayload(apiVariantRollbackConfigurableFamily(), 'vrb-config-rollback', 'vrb-taken-variant'))
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['variants.0.sku']]);

    expect($announced->getArrayCopy())->not->toContain('vrb-config-rollback');

    $this->assertDatabaseMissing('products', ['sku' => 'vrb-config-rollback']);
});

it('rolls back the configurable product when its variant fails after the parent insert', function (): void {
    $announced = apiVariantRollbackAnnouncedSkus();

    Product::created(function (Product $product): void {
        if ($product->sku === 'vrb-after-insert-variant') {
            throw new RuntimeException('The variant insert failed after the parent was saved.');
        }
    });

    $response = $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.configurable_products.store'), apiVariantRollbackConfigurablePayload(apiVariantRollbackConfigurableFamily(), 'vrb-after-insert-parent', 'vrb-after-insert-variant'));

    expect($response->isSuccessful())->toBeFalse()
        ->and($announced->getArrayCopy())->not->toContain('vrb-after-insert-parent');

    $this->assertDatabaseMissing('products', ['sku' => 'vrb-after-insert-parent']);
    $this->assertDatabaseMissing('products', ['sku' => 'vrb-after-insert-variant']);
});

it('creates the configurable product when the rejected request is retried with a free variant sku', function (): void {
    Product::factory()->simple()->create(['sku' => 'vrb-taken-retry', 'values' => ['common' => ['sku' => 'vrb-taken-retry']]]);

    $family = apiVariantRollbackConfigurableFamily();

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.configurable_products.store'), apiVariantRollbackConfigurablePayload($family, 'vrb-config-retry', 'vrb-taken-retry'))
        ->assertStatus(422);

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.configurable_products.store'), apiVariantRollbackConfigurablePayload($family, 'vrb-config-retry', 'vrb-free-variant'))
        ->assertCreated();

    $parent = Product::where('sku', 'vrb-config-retry')->first();

    expect($parent)->not->toBeNull()
        ->and(Product::where('sku', 'vrb-free-variant')->value('parent_id'))->toBe($parent->id);
});

it('rolls back a variant created under a configurable parent when its save fails after the insert', function (): void {
    $family = apiVariantRollbackConfigurableFamily();

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.configurable_products.store'), apiVariantRollbackConfigurablePayload($family, 'vrb-plain-parent', 'vrb-plain-first'))
        ->assertCreated();

    [$first, $second] = apiVariantRollbackConfigurableAxes($family);

    Product::created(function (Product $product): void {
        if ($product->sku === 'vrb-plain-leaf') {
            throw new RuntimeException('The variant save failed after its insert.');
        }
    });

    $response = $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.products.store'), [
            'parent'  => 'vrb-plain-parent',
            'family'  => $family->code,
            'values'  => ['common' => ['sku' => 'vrb-plain-leaf']],
            'variant' => ['attributes' => [$first->code => $first->options->last()->code, $second->code => $second->options->last()->code]],
        ]);

    expect($response->isSuccessful())->toBeFalse();

    $this->assertDatabaseMissing('products', ['sku' => 'vrb-plain-leaf']);

    expect(Product::where('sku', 'vrb-plain-parent')->sole()->variants()->pluck('sku')->all())->toBe(['vrb-plain-first']);
});

it('rolls back a configurable product update that fails after the parent is saved', function (): void {
    $family = apiVariantRollbackConfigurableFamily();

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.configurable_products.store'), apiVariantRollbackConfigurablePayload($family, 'vrb-update-parent', 'vrb-update-variant'))
        ->assertCreated();

    $parent = Product::where('sku', 'vrb-update-parent')->sole();
    $parent->update(['status' => 1]);

    Product::updated(function (Product $product): void {
        if ($product->sku === 'vrb-update-parent') {
            throw new RuntimeException('The configurable update failed after the parent was saved.');
        }
    });

    $response = $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.configurable_products.update', ['code' => 'vrb-update-parent']), [
            'status' => false,
            'parent' => null,
            'family' => $family->code,
            'values' => ['common' => ['sku' => 'vrb-update-parent']],
        ]);

    expect($response->isSuccessful())->toBeFalse()
        ->and($parent->fresh()->status)->toBeTrue();
});

it('refuses a variant under an existing product from a key that may only create products', function (): void {
    $family = apiVariantRollbackConfigurableFamily();

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.configurable_products.store'), apiVariantRollbackConfigurablePayload($family, 'vrb-scope-parent', 'vrb-scope-first'))
        ->assertCreated();

    [$first, $second] = apiVariantRollbackConfigurableAxes($family);

    $payload = [
        'parent'  => 'vrb-scope-parent',
        'family'  => $family->code,
        'values'  => ['common' => ['sku' => 'vrb-scope-leaf']],
        'variant' => ['attributes' => [$first->code => $first->options->last()->code, $second->code => $second->options->last()->code]],
    ];

    app('auth')->forgetGuards();

    $this->withHeaders($this->getAuthenticationHeaders('custom', ['api.catalog.products', 'api.catalog.products.create']))
        ->json('POST', route('admin.api.products.store'), $payload)
        ->assertForbidden()
        ->assertJson(['error' => trans('admin::app.common.unauthorized')]);

    $this->assertDatabaseMissing('products', ['sku' => 'vrb-scope-leaf']);

    app('auth')->forgetGuards();

    $this->withHeaders($this->getAuthenticationHeaders('custom', ['api.catalog.products', 'api.catalog.products.create', 'api.catalog.products.edit']))
        ->json('POST', route('admin.api.products.store'), $payload)
        ->assertCreated();

    expect(Product::where('sku', 'vrb-scope-leaf')->value('parent_id'))->toBe(Product::where('sku', 'vrb-scope-parent')->value('id'));
});

it('still lets a create only key create a product without a parent', function (): void {
    $this->withHeaders($this->getAuthenticationHeaders('custom', ['api.catalog.products', 'api.catalog.products.create']))
        ->json('POST', route('admin.api.products.store'), [
            'family' => apiVariantRollbackConfigurableFamily()->code,
            'values' => ['common' => ['sku' => 'vrb-scope-plain']],
        ])
        ->assertCreated();
});

it('rolls back a product update that fails after the row is saved', function (string $method, string $routeName, string $type): void {
    $family = apiVariantRollbackConfigurableFamily();

    if ($type === 'configurable') {
        $this->withHeaders($this->headers)
            ->json('POST', route('admin.api.configurable_products.store'), apiVariantRollbackConfigurablePayload($family, 'vrb-save-unit', 'vrb-save-unit-variant'))
            ->assertCreated();
    } else {
        $this->withHeaders($this->headers)
            ->json('POST', route('admin.api.products.store'), ['family' => $family->code, 'values' => ['common' => ['sku' => 'vrb-save-unit']]])
            ->assertCreated();
    }

    $product = Product::where('sku', 'vrb-save-unit')->sole();
    $product->update(['status' => 1]);

    $announced = new ArrayObject;
    Event::listen('catalog.product.update.after', function (Product $updated) use ($announced): void {
        $announced[] = $updated->sku;
    });

    $rowSaved = new ArrayObject;

    Product::updated(function (Product $updated) use ($rowSaved): void {
        if ($updated->sku === 'vrb-save-unit') {
            $rowSaved[] = true;
        }
    });

    app()->resolving(ProductAssociationRepository::class, function () use ($rowSaved): void {
        if (count($rowSaved) > 0) {
            throw new RuntimeException('The association sync failed after the row was saved.');
        }
    });

    $payload = $method === 'PUT'
        ? ['status' => false, 'family' => $family->code, 'values' => ['common' => ['sku' => 'vrb-save-unit']]]
        : ['status' => false];

    $response = $this->withHeaders($this->headers)->json($method, route($routeName, ['vrb-save-unit']), $payload);

    expect($response->isSuccessful())->toBeFalse()
        ->and($product->fresh()->status)->toBeTrue()
        ->and($announced->getArrayCopy())->toBe([]);
})->with([
    'simple PUT'         => ['PUT', 'admin.api.products.update', 'simple'],
    'simple PATCH'       => ['PATCH', 'admin.api.products.patch', 'simple'],
    'configurable PATCH' => ['PATCH', 'admin.api.configurable_products.patch', 'configurable'],
]);

it('rejects a variant whose sku is the configurable parent sku', function (): void {
    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.configurable_products.store'), apiVariantRollbackConfigurablePayload(apiVariantRollbackConfigurableFamily(), 'vrb-same-sku', 'vrb-same-sku'))
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['variants.0.sku']]);

    $this->assertDatabaseMissing('products', ['sku' => 'vrb-same-sku']);
});

it('refuses a variant group under an existing product from a key that may only create products', function (): void {
    [$family, $color, , $group] = apiVariantRollbackGroup('vrbscope');

    $payload = [
        'type'   => ProductType::VariantGroup->value,
        'family' => $family->code,
        'parent' => Product::query()->whereKey($group->parent_id)->value('sku'),
        'values' => ['common' => ['sku' => 'vrb-scope-new-group', $color->code => $color->options->last()->code]],
    ];

    app('auth')->forgetGuards();

    $this->withHeaders($this->getAuthenticationHeaders('custom', ['api.catalog.products', 'api.catalog.products.create']))
        ->json('POST', route('admin.api.configurable_products.store'), $payload)
        ->assertForbidden()
        ->assertJson(['error' => trans('admin::app.common.unauthorized')]);

    $this->assertDatabaseMissing('products', ['sku' => 'vrb-scope-new-group']);

    app('auth')->forgetGuards();

    $this->withHeaders($this->getAuthenticationHeaders('custom', ['api.catalog.products', 'api.catalog.products.create', 'api.catalog.products.edit']))
        ->json('POST', route('admin.api.configurable_products.store'), $payload)
        ->assertCreated();

    expect(Product::where('sku', 'vrb-scope-new-group')->value('parent_id'))->toBe($group->parent_id);
});

it('rejects a child family that differs from the group before validating its values', function (): void {
    [, , $size, $group] = apiVariantRollbackGroup('mismatch');
    $payload = apiVariantRollbackPayload('mismatched-child', AttributeFamily::factory()->create(), $group, $size);

    $this->withHeaders($this->headers)->postJson(route('admin.api.products.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('family');

    $this->assertDatabaseMissing('products', ['sku' => 'mismatched-child']);
});

it('rejects nested attributes outside the configurable family before creating either SKU', function (): void {
    $payload = apiVariantRollbackConfigurablePayload(apiVariantRollbackConfigurableFamily(), 'nested-parent', 'nested-child');
    $attribute = Attribute::factory()->create(['code' => 'battery_life_hours_'.uniqid(), 'type' => 'text']);
    $payload['variants'][0]['attributes'][$attribute->code] = '24';

    $this->withHeaders($this->headers)->postJson(route('admin.api.configurable_products.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('variants.0.attributes.'.$attribute->code);

    $this->assertDatabaseMissing('products', ['sku' => 'nested-parent']);
    $this->assertDatabaseMissing('products', ['sku' => 'nested-child']);
});

it('rejects a standalone value assigned only to a variant structure', function (): void {
    [$family, , $size] = apiVariantRollbackGroup('standalone');
    $this->withHeaders($this->headers)->postJson(route('admin.api.products.store'), [
        'family' => $family->code,
        'values' => ['common' => ['sku' => 'standalone-test', $size->code => $size->options->first()->code]],
    ])->assertUnprocessable()->assertJsonValidationErrors('common.'.$size->code);

    $this->assertDatabaseMissing('products', ['sku' => 'standalone-test']);
});

it('rejects leaf attributes assigned only to a sibling structure in the same family', function (): void {
    [$family, , $size, $group] = apiVariantRollbackGroup('leaf');
    $other = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'other_structure',
        'levels'              => 1,
    ]);
    $other->placements()->create([
        'attribute_id' => Attribute::factory()->create(['code' => 'unrelated_field', 'type' => 'text'])->id,
        'level'        => 'variant',
    ]);

    $payload = apiVariantRollbackPayload('unrelated-leaf', $family, $group, $size);
    $payload['variant']['attributes']['unrelated_field'] = 'invalid';

    $this->withHeaders($this->headers)->postJson(route('admin.api.products.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('variant.attributes.unrelated_field');

    $this->assertDatabaseMissing('products', ['sku' => 'unrelated-leaf']);
});
