<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;
use Webkul\DataTransfer\Helpers\Error;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;

beforeEach(function (): void {
    $this->loginAsAdmin();

    $cache = new ReflectionProperty(Importer::class, 'staticInitCache');
    $cache->setValue(null, null);
});

/**
 * Build a family with two independently unique text attributes.
 *
 * @param  array<string, mixed>  $scope
 * @return array{0: AttributeFamily, 1: Attribute, 2: Attribute}
 */
function familyWithTwoUniqueAttributes(array $scope = []): array
{
    $first = Attribute::factory()->create(['type' => 'text', 'is_unique' => 1, ...$scope]);
    $second = Attribute::factory()->create(['type' => 'text', 'is_unique' => 1, ...$scope]);

    $family = AttributeFamily::factory()->create();
    AttributeFamily::factory()->linkAttributeGroupToFamily($family);
    $family->refresh();
    AttributeFamily::factory()->linkAttributesToFamily($family, Attribute::whereIn('code', ['sku', 'status'])->get());
    AttributeFamily::factory()->linkAttributesToFamily($family, collect([$first, $second]));

    return [$family->fresh(), $first, $second];
}

/** Prepare a product importer with isolated error tracking. */
function uniqueValuesImporter(): Importer
{
    $importer = app(Importer::class)->setImport(JobTrack::factory()->create());
    $importer->setErrorHelper(app(Error::class));

    return $importer;
}

/**
 * Build a valid product row with field overrides.
 *
 * @param  array<string, string>  $values
 * @return array<string, string>
 */
function uniqueValuesRow(AttributeFamily $family, array $values): array
{
    return [
        'sku'              => 'unique-row-'.uniqid(),
        'type'             => ProductType::Simple->value,
        'attribute_family' => $family->code,
        'channel'          => 'default',
        'locale'           => 'en_US',
        'status'           => 'true',
        ...$values,
    ];
}

it('rejects an in-file duplicate of any unique attribute, not only the last one checked', function (): void {
    [$family, $first, $second] = familyWithTwoUniqueAttributes();

    $importer = uniqueValuesImporter();

    $original = uniqueValuesRow($family, [$first->code => 'first-a', $second->code => 'second-a']);
    $duplicateOfFirst = uniqueValuesRow($family, [$first->code => 'first-a', $second->code => 'second-b']);
    $duplicateOfSecond = uniqueValuesRow($family, [$first->code => 'first-c', $second->code => 'second-a']);

    expect($importer->validateRow($original, 1))->toBeTrue()
        ->and($importer->validateRow($duplicateOfFirst, 2))->toBeFalse()
        ->and($importer->validateRow($duplicateOfSecond, 3))->toBeFalse()
        ->and($importer->validateRow(uniqueValuesRow($family, [$first->code => 'first-c', $second->code => 'second-b']), 4))->toBeTrue();
});

it('rejects an in-file duplicate of a scoped unique attribute within the same scope', function (array $scope): void {
    [$family, $first] = familyWithTwoUniqueAttributes($scope);

    $importer = uniqueValuesImporter();

    expect($importer->validateRow(uniqueValuesRow($family, [$first->code => 'scoped-a']), 1))->toBeTrue()
        ->and($importer->validateRow(uniqueValuesRow($family, [$first->code => 'scoped-a']), 2))->toBeFalse();
})->with([
    'per locale'             => [['value_per_locale' => 1]],
    'per channel'            => [['value_per_channel' => 1]],
    'per channel and locale' => [['value_per_locale' => 1, 'value_per_channel' => 1]],
]);

it('accepts the same scoped unique value in a different locale', function (): void {
    [$family, $first] = familyWithTwoUniqueAttributes(['value_per_locale' => 1]);

    $otherLocale = Locale::factory()->create(['status' => 1]);
    Channel::where('code', 'default')->firstOrFail()->locales()->attach($otherLocale);

    $importer = uniqueValuesImporter();

    expect($importer->validateRow(uniqueValuesRow($family, [$first->code => 'scoped-a']), 1))->toBeTrue()
        ->and($importer->validateRow([...uniqueValuesRow($family, [$first->code => 'scoped-a']), 'locale' => $otherLocale->code], 2))->toBeTrue();
});

it('compares unique values and owners as strings across product scopes', function (array $scope): void {
    [$family, $first] = familyWithTwoUniqueAttributes($scope);
    $importer = uniqueValuesImporter();
    $row = uniqueValuesRow($family, ['sku' => '00123', $first->code => '0']);

    expect($importer->validateRow($row, 1))->toBeTrue()
        ->and($importer->validateRow($row, 2))->toBeTrue()
        ->and($importer->validateRow([...$row, 'sku' => '123'], 3))->toBeFalse()
        ->and($importer->validateRow(uniqueValuesRow($family, [$first->code => '0123']), 4))->toBeTrue()
        ->and($importer->validateRow(uniqueValuesRow($family, [$first->code => '123']), 5))->toBeTrue();
})->with([
    'common'                 => [[]],
    'per locale'             => [['value_per_locale' => 1]],
    'per channel'            => [['value_per_channel' => 1]],
    'per channel and locale' => [['value_per_locale' => 1, 'value_per_channel' => 1]],
]);

it('accepts a scoped unique value in another channel', function (): void {
    [$family, $first] = familyWithTwoUniqueAttributes(['value_per_channel' => 1]);
    $channel = Channel::factory()->create();
    $channel->locales()->syncWithoutDetaching([Locale::where('code', 'en_US')->firstOrFail()->id]);
    $importer = uniqueValuesImporter();

    expect($importer->validateRow(uniqueValuesRow($family, [$first->code => 'same']), 1))->toBeTrue()
        ->and($importer->validateRow(uniqueValuesRow($family, ['channel' => $channel->code, $first->code => 'same']), 2))->toBeTrue();
});

it('rejects duplicate values accepted independently by two workers', function (): void {
    [$family, $first] = familyWithTwoUniqueAttributes();
    $importer = uniqueValuesImporter();
    $accept = new ReflectionMethod($importer, 'acceptWorkerRow');
    $original = uniqueValuesRow($family, [$first->code => 'same']);
    $duplicate = uniqueValuesRow($family, [$first->code => 'same']);

    $accept->invoke($importer, $original, 1);
    $accept->invoke($importer, $duplicate, 2);

    expect($importer->validateRow($original, 1))->toBeTrue()
        ->and($importer->validateRow($duplicate, 2))->toBeFalse();
});

it('lets the database owner keep its value after another SKU was rejected', function (): void {
    [$family, $attribute] = familyWithTwoUniqueAttributes();
    $owner = Product::factory()->simple()->create(['attribute_family_id' => $family->id]);
    $importer = uniqueValuesImporter();
    (new ReflectionProperty($importer, 'skuStorage'))->getValue($importer)->load([$owner->sku]);
    (new ReflectionProperty($importer, 'existingUniqueDBValues'))->setValue($importer, [
        $attribute->code => ['common' => ['owned' => $owner->id]],
    ]);
    $row = uniqueValuesRow($family, [$attribute->code => 'owned']);

    expect($importer->validateRow($row, 1))->toBeFalse()
        ->and($importer->validateRow([...$row, 'sku' => $owner->sku], 2))->toBeTrue();
});
