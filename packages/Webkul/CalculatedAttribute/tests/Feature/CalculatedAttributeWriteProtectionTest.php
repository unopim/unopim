<?php

use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\CalculatedAttribute\Services\AttributeRegistry;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Create a calculated attribute and a text attribute and return both codes.
 *
 * @return array{0: string, 1: string}
 */
function calcWriteAttributes(): array
{
    $text = Attribute::factory()->create([
        'code'              => 'txt_'.Str::random(6),
        'type'              => 'text',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
    ]);

    $calculated = Attribute::factory()->create([
        'code'              => 'calc_'.Str::random(6),
        'type'              => 'calculated',
        'formula'           => 'upper(sku)',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
    ]);

    app(AttributeRegistry::class)->flush();

    return [$calculated->code, $text->code];
}

/**
 * Put the given attributes into a family, so the API accepts values for them.
 */
function calcAttachToFamily(AttributeFamily $family, string ...$codes): void
{
    $mapping = $family->attributeFamilyGroupMappings()->firstOrFail();

    foreach (Attribute::query()->whereIn('code', $codes)->get() as $position => $attribute) {
        $mapping->customAttributes()->attach($attribute, ['position' => 1000 + $position]);
    }
}

/**
 * Get a product's stored values straight from the database.
 *
 * @return array<string, mixed>
 */
function calcStoredValues(string $sku): array
{
    $raw = Product::query()->where('sku', $sku)->firstOrFail()->getRawOriginal('values');

    return is_string($raw) ? (array) json_decode($raw, true) : [];
}

it('does not store a calculated value sent through the api product update', function (string $method, string $route): void {
    [$calculated, $text] = calcWriteAttributes();

    $product = Product::factory()->simple()->create();

    calcAttachToFamily($product->attribute_family, $calculated, $text);

    $this->withHeaders($this->getAuthenticationHeaders())
        ->json($method, route($route, $route === 'admin.api.products.patch' ? ['sku' => $product->sku] : ['code' => $product->sku]), [
            'sku'    => $product->sku,
            'parent' => null,
            'family' => $product->attribute_family->code,
            'values' => ['common' => ['sku' => $product->sku, $calculated => 'FORGED', $text => 'kept']],
        ])
        ->assertSuccessful();

    $stored = calcStoredValues($product->sku);

    expect($stored['common'] ?? [])->not->toHaveKey($calculated)
        ->and($stored['common'][$text] ?? null)->toBe('kept');
})->with([
    'put'   => ['PUT', 'admin.api.products.update'],
    'patch' => ['PATCH', 'admin.api.products.patch'],
]);

it('does not store a calculated value sent through the api product create', function (): void {
    [$calculated, $text] = calcWriteAttributes();

    $existing = Product::factory()->simple()->create();
    $sku = 'CALCW-'.Str::random(6);

    calcAttachToFamily($existing->attribute_family, $calculated, $text);

    $this->withHeaders($this->getAuthenticationHeaders())
        ->json('POST', route('admin.api.products.store'), [
            'sku'    => $sku,
            'parent' => null,
            'family' => $existing->attribute_family->code,
            'values' => ['common' => ['sku' => $sku, $calculated => 'FORGED', $text => 'kept']],
        ])
        ->assertSuccessful();

    expect(calcStoredValues($sku)['common'] ?? [])->not->toHaveKey($calculated);
});

it('drops calculated values in every scope on the repository paths bulk edit and the ai tools use', function (): void {
    [$calculated, $text] = calcWriteAttributes();

    $product = Product::factory()->simple()->create();

    app(ProductRepository::class)->updateWithValues(['values' => [
        'common'                  => ['sku' => $product->sku, $calculated => 'X', $text => 'kept'],
        'locale_specific'         => ['en_US' => [$calculated => 'X']],
        'channel_specific'        => ['default' => [$calculated => 'X']],
        'channel_locale_specific' => ['default' => ['en_US' => [$calculated => 'X', $text => 'kept']]],
    ]], $product->id);

    $stored = calcStoredValues($product->sku);

    expect(json_encode($stored))->not->toContain($calculated)
        ->and($stored['common'][$text])->toBe('kept')
        ->and($stored['channel_locale_specific']['default']['en_US'][$text])->toBe('kept');
});
