<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Webhook\Models\Webhook;
use Webkul\Webhook\Services\ProductVariantStructureResolver;
use Webkul\Webhook\Services\WebhookService;

beforeEach(function (): void {
    Webhook::query()->update(['is_active' => false]);
    Webhook::create([
        'name'      => 'Variant structure',
        'url'       => 'https://1.1.1.1/hook',
        'is_active' => true,
        'events'    => ['product.created', 'product.updated'],
    ]);
});

function webhookAxis(array $optionCodes): Attribute
{
    $attribute = Attribute::factory()->make(['code' => 'axis_'.Str::random(8), 'type' => 'select']);
    $attribute->save();
    $attribute->options()->createMany(array_map(
        fn (string $code): array => ['code' => $code],
        $optionCodes
    ));

    return $attribute;
}

function webhookConfigurable(array ...$optionsByLevel): array
{
    $root = Product::factory()->configurable()->create();
    $structure = VariantStructure::create([
        'attribute_family_id' => $root->attribute_family_id,
        'code'                => 'structure_'.Str::random(8),
        'levels'              => count($optionsByLevel),
    ]);
    $codes = [];

    foreach ($optionsByLevel as $index => $optionCodes) {
        $attribute = webhookAxis($optionCodes);
        $structure->axes()->create(['attribute_id' => $attribute->id, 'level' => 'level_'.($index + 1), 'position' => 0]);
        $root->super_attributes()->attach($attribute->id);
        $codes[] = $attribute->code;
    }

    $root->update(['variant_structure_id' => $structure->id]);

    return [$root, $structure, ...$codes];
}

function webhookVariant(Product $parent, array $values, ProductType $type = ProductType::Simple): Product
{
    return Product::factory()->create([
        'type'                => $type->value,
        'parent_id'           => $parent->id,
        'attribute_family_id' => $parent->attribute_family_id,
        'values'              => ['common' => $values],
    ]);
}

it('reports the configured axes before variants exist and only assigned options after an update', function (): void {
    Http::fake();
    [$root, $structure, $color] = webhookConfigurable(['0', 'unused']);
    $service = app(WebhookService::class);
    $service->sendCreatedToWebhook($root);

    $child = webhookVariant($root, [$color => '0', 'private_note' => 'hidden']);
    $service->sendDataToWebhook($root->fresh());
    $service->sendCreatedToWebhook($child);

    Http::assertSentCount(3);
    $requests = Http::recorded()->map(fn (array $pair): array => $pair[0]->data()['data'][0]);
    $expected = [
        'code'       => $structure->code,
        'levels'     => 1,
        'axis_order' => ['level_1' => [$color]],
        'axes'       => ['level_1' => [$color => []]],
    ];

    expect($requests[0]['variant_structure'])->toEqual($expected);
    $expected['axes']['level_1'][$color] = ['0'];

    expect($requests[1]['variant_structure'])->toEqual($expected)
        ->and($requests[1]['variants'])->toBe([['sku' => $child->sku, 'status' => true]])
        ->and($requests[2]['variant_structure'])->toEqual($expected + ['parent_sku' => $root->sku]);
});

it('keeps inherited axes and sibling assignments separate in bulk payloads', function (): void {
    Http::fake();
    [$root, $structure, $color, $size] = webhookConfigurable(['red', 'blue'], ['s', 'm']);
    $group = webhookVariant($root, [$color => 'red'], ProductType::VariantGroup);
    $leaf = webhookVariant($group, [$size => 's', 'private_note' => 'hidden']);
    webhookVariant($group, [$size => 'm']);
    $other = webhookVariant($root, [$color => 'blue'], ProductType::VariantGroup);
    webhookVariant($other, [$size => 's']);
    $simple = Product::factory()->create();

    app(WebhookService::class)->sendBatchCreatedByIds([$root->id, $group->id, $leaf->id, $simple->id]);

    Http::assertSentCount(1);
    $rows = collect(Http::recorded()->first()[0]->data()['data'])->keyBy('id');
    $expected = [
        'code'       => $structure->code,
        'levels'     => 2,
        'axis_order' => ['level_1' => [$color], 'level_2' => [$size]],
        'axes'       => ['level_1' => [$color => ['red', 'blue']], 'level_2' => [$size => ['s', 'm']]],
    ];

    foreach ($rows as $row) {
        expect($row)->not->toHaveKey('root_parent')
            ->not->toHaveKey('variant_axes');
    }

    expect($rows[$root->id])->toHaveKey('parent', null)
        ->and($rows[$group->id]['parent'])->toBe($root->sku)
        ->and($rows[$leaf->id]['parent'])->toBe($group->sku)
        ->and($rows[$root->id]['variant_structure'])->toEqual($expected)
        ->and($rows[$simple->id])->not->toHaveKey('variant_structure');

    $expected['parent_sku'] = $root->sku;
    $expected['axes'] = ['level_1' => [$color => ['red']], 'level_2' => [$size => []]];
    expect($rows[$group->id]['variant_structure'])->toEqual($expected);

    $expected['axes']['level_2'][$size] = ['s'];
    expect($rows[$leaf->id]['variant_structure'])->toEqual($expected);
});

it('falls back to super attributes for legacy configurable products', function (): void {
    Http::fake();
    [$root, $structure, $color] = webhookConfigurable(['red']);
    $structure->delete();
    $child = webhookVariant($root, [$color => 'red']);

    app(WebhookService::class)->sendDataToWebhook($child);

    Http::assertSentCount(1);
    expect(Http::recorded()->first()[0]->data()['data'][0]['variant_structure'])->toEqual([
        'code'       => null,
        'levels'     => 1,
        'parent_sku' => $root->sku,
        'axis_order' => ['level_1' => [$color]],
        'axes'       => ['level_1' => [$color => ['red']]],
    ]);
});

it('omits the structure for an invalid hierarchy without losing the webhook', function (): void {
    Http::fake();
    [$root, , $color] = webhookConfigurable(['red'], ['s']);
    $child = webhookVariant($root, [$color => 'red']);

    app(WebhookService::class)->sendDataToWebhook($child);

    Http::assertSentCount(1);
    expect(Http::recorded()->first()[0]->data()['data'][0])->toMatchArray(['sku' => $child->sku])
        ->not->toHaveKey('variant_structure');
});

it('loads multiple axes and configurable trees without per-product queries', function (): void {
    [$root, $structure, $color] = webhookConfigurable(['red']);
    $size = webhookAxis(['m']);
    $structure->axes()->create(['attribute_id' => $size->id, 'level' => 'level_1', 'position' => 1]);
    $child = webhookVariant($root, [$color => 'red', $size->code => 'm']);
    [$other, , $finish] = webhookConfigurable(['black']);
    $otherChild = webhookVariant($other, [$finish => 'black']);
    $resolver = app(ProductVariantStructureResolver::class);

    DB::enableQueryLog();

    try {
        $resolver->resolve([$root, $child]);
        $singleCount = count(DB::getQueryLog());
        DB::flushQueryLog();

        $results = $resolver->resolve([$root, $child, $other, $otherChild]);
        $batchCount = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($batchCount)->toBeLessThanOrEqual($singleCount)
        ->and($results[$root->id]['variant_structure']['axes']['level_1'])->toBe([$color => ['red'], $size->code => ['m']])
        ->and($results[$other->id]['variant_structure']['axes']['level_1'])->toBe([$finish => ['black']]);
});
