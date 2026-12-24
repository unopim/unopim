<?php

use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\DataTransfer\Helpers\Error;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAxis;

/**
 * Blank cell handling in the product import.
 */
function blankImportAttribute(string $type, bool $perLocale = false, bool $perChannel = false): Attribute
{
    $optionCodes = match ($type) {
        'select'      => ['red', 'green'],
        'multiselect' => ['red', 'blue'],
        default       => [],
    };

    return Attribute::factory()->withOptionCodes($optionCodes)->create([
        'code'              => 'blank_'.strtolower(Str::random(8)),
        'type'              => $type,
        'value_per_locale'  => $perLocale,
        'value_per_channel' => $perChannel,
    ]);
}

/**
 * A job whose profile has the blank clearing option on or off.
 *
 * @param  array<string, mixed>  $data
 */
function blankImportJob(bool $clearBlanks = true, array $data = []): JobTrack
{
    return (new JobTrack($data))->setRelation('jobInstance', new JobInstances([
        'filters' => ['clear_blank_values' => $clearBlanks ? '1' : '0'],
    ]));
}

/**
 * Run rows of one SKU through the importer and return what would be saved.
 *
 * @param  list<Attribute>  $attributes
 * @param  array<string, mixed>  $stored
 * @param  list<array<string, ?string>>  $rows
 * @return array<string, mixed>
 */
function importBlankRows(array $attributes, array $stored, array $rows, bool $isExisting = true, bool $clearBlanks = true): array
{
    $family = AttributeFamily::factory()->create();
    $sku = 'blank-'.Str::random(8);

    if ($isExisting) {
        Product::factory()->create([
            'sku'                 => $sku,
            'attribute_family_id' => $family->id,
            'values'              => $stored,
        ]);
    }

    $importer = resolve(Importer::class);

    foreach ([
        'typeFamilyAttributes'       => ['simple' => [$family->code => collect($attributes)]],
        'typeFamilyAttributesByCode' => [],
        'attributeScopeCache'        => [],
        'channelsAndLocales'         => ['default' => ['en_US', 'fr_FR']],
        'import'                     => blankImportJob($clearBlanks),
    ] as $property => $value) {
        (new ReflectionProperty(Importer::class, $property))->setValue($importer, $value);
    }

    $products = [];

    foreach ($rows as $row) {
        $importer->prepareProducts($row + [
            'sku'              => $sku,
            'type'             => 'simple',
            'attribute_family' => $family->code,
            'channel'          => 'default',
            'locale'           => 'en_US',
        ], $products, $isExisting);
    }

    return $products[$isExisting ? 'update' : 'insert'][$sku]['values'];
}

it('clears a stored value when its cell is blank', function (string $type, mixed $stored): void {
    $attribute = blankImportAttribute($type);
    $kept = blankImportAttribute('text');

    $values = importBlankRows(
        [$attribute, $kept],
        ['common' => [$attribute->code => $stored, $kept->code => 'untouched']],
        [[$attribute->code => null]],
    );

    expect($values['common'])->not->toHaveKey($attribute->code)
        ->and($values['common'][$kept->code])->toBe('untouched');
})->with([
    'text'        => ['text', 'Red'],
    'textarea'    => ['textarea', 'Long copy'],
    'select'      => ['select', 'red'],
    'multiselect' => ['multiselect', 'red,blue'],
    'boolean'     => ['boolean', 'true'],
    'date'        => ['date', '2026-01-01'],
    'image'       => ['image', 'product/1/image/a.png'],
    'gallery'     => ['gallery', ['product/1/gallery/a.png']],
    'measurement' => ['measurement', ['unit' => 'KILOGRAM', 'amount' => '2']],
]);

it('keeps a stored value on a blank cell when the option is off', function (string $type, mixed $stored): void {
    $attribute = blankImportAttribute($type);

    $values = importBlankRows(
        [$attribute],
        ['common' => [$attribute->code => $stored]],
        [[$attribute->code => null]],
        clearBlanks: false,
    );

    expect($values['common'][$attribute->code])->toBe($stored);
})->with([
    'text'        => ['text', 'Red'],
    'measurement' => ['measurement', ['unit' => 'KILOGRAM', 'amount' => '2']],
]);

it('clears only the scope the row addresses', function (bool $perLocale, bool $perChannel, string $path): void {
    $attribute = blankImportAttribute('text', $perLocale, $perChannel);

    $stored = [];
    data_set($stored, $path.'.'.$attribute->code, 'Old');
    data_set($stored, 'locale_specific.fr_FR.other', 'Autre');

    $values = importBlankRows([$attribute], $stored, [[$attribute->code => null]]);

    expect(data_get($values, $path.'.'.$attribute->code))->toBeNull()
        ->and($values['locale_specific']['fr_FR']['other'])->toBe('Autre');
})->with([
    'locale'         => [true, false, 'locale_specific.en_US'],
    'channel'        => [false, true, 'channel_specific.default'],
    'channel locale' => [true, true, 'channel_locale_specific.default.en_US'],
]);

it('clears only the currency whose price cell is blank', function (): void {
    $price = blankImportAttribute('price');

    $values = importBlankRows(
        [$price],
        ['common' => [$price->code => ['USD' => '10', 'EUR' => '9']]],
        [[$price->code.' (USD)' => null, $price->code.' (EUR)' => '8']],
    );

    expect($values['common'][$price->code])->toBe(['EUR' => '8']);
});

it('removes a price whose every currency cell is blank', function (): void {
    $price = blankImportAttribute('price');
    $kept = blankImportAttribute('text');

    $values = importBlankRows(
        [$price, $kept],
        ['common' => [$price->code => ['USD' => '10'], $kept->code => 'untouched']],
        [[$price->code.' (USD)' => null]],
    );

    expect($values['common'])->not->toHaveKey($price->code);
});

it('keeps a stored value when the file has no column for it', function (): void {
    $attribute = blankImportAttribute('text');
    $other = blankImportAttribute('text');

    $values = importBlankRows(
        [$attribute, $other],
        ['common' => [$attribute->code => 'Red']],
        [[$other->code => 'new']],
    );

    expect($values['common'])->toMatchArray([$attribute->code => 'Red', $other->code => 'new']);
});

it('does not bring a cleared value back on a later row of the same product', function (bool $withOtherValue): void {
    $attribute = blankImportAttribute('text');
    $localized = blankImportAttribute('text', true);

    $stored = [$attribute->code => 'Red'] + ($withOtherValue ? ['sku' => 'x'] : []);

    $values = importBlankRows(
        [$attribute, $localized],
        ['common' => $stored],
        [
            [$attribute->code => null],
            [$localized->code => 'Bonjour', 'locale' => 'fr_FR'],
        ],
    );

    expect($values['common'] ?? [])->not->toHaveKey($attribute->code);
})->with(['other values remain' => true, 'nothing else stored' => false]);

it('stores nothing for a blank cell on a new product', function (): void {
    $attribute = blankImportAttribute('text');

    $values = importBlankRows([$attribute], [], [[$attribute->code => null]], isExisting: false);

    expect($values['common'] ?? [])->not->toHaveKey($attribute->code);
});

it('keeps the variant axis of a variant group whose axis cell is blank', function (bool $withParentColumn): void {
    $family = AttributeFamily::factory()->create();
    $axis = blankImportAttribute('select');
    $other = blankImportAttribute('text');

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'st_'.Str::random(8),
        'name'                => 'Blank axis',
        'levels'              => 2,
    ]);

    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $axis->id, 'level' => 'level_1', 'position' => 0],
    ]);

    $parent = Product::factory()->create([
        'sku'                  => 'blank-'.Str::random(8),
        'type'                 => 'configurable',
        'attribute_family_id'  => $family->id,
        'variant_structure_id' => $structure->id,
    ]);

    $group = Product::factory()->create([
        'sku'                 => $parent->sku.'-green',
        'type'                => 'variant_group',
        'parent_id'           => $parent->id,
        'attribute_family_id' => $family->id,
        'values'              => ['common' => [$axis->code => 'green', $other->code => 'Old']],
    ]);

    $importer = resolve(Importer::class);

    foreach ([
        'typeFamilyAttributes'       => ['variant_group' => [$family->code => collect([$axis, $other])]],
        'typeFamilyAttributesByCode' => [],
        'attributeScopeCache'        => [],
        'attributeFamiliesByCode'    => [$family->code => $family],
        'channelsAndLocales'         => ['default' => ['en_US']],
        'import'                     => blankImportJob(),
    ] as $property => $value) {
        (new ReflectionProperty(Importer::class, $property))->setValue($importer, $value);
    }

    $products = [];

    (new ReflectionMethod(Importer::class, 'preloadExistingProductsForImport'))->invoke($importer, [$group->sku, $parent->sku]);

    $importer->prepareProducts([
        'sku'              => $group->sku,
        'type'             => 'variant_group',
        'parent'           => $withParentColumn ? $parent->sku : null,
        'attribute_family' => $family->code,
        'channel'          => 'default',
        'locale'           => 'en_US',
        $axis->code        => null,
        $other->code       => null,
    ], $products, true);

    $values = $products['update'][$group->sku]['values'];

    expect($values['common'][$axis->code])->toBe('green')
        ->and($values['common'])->not->toHaveKey($other->code);
})->with(['with a parent column' => true, 'without a parent column' => false]);

it('keeps a super attribute of a variant that has no variant structure', function (): void {
    $family = AttributeFamily::factory()->create();
    $axis = blankImportAttribute('select');

    $parent = Product::factory()->create([
        'sku'                 => 'blank-'.Str::random(8),
        'type'                => 'configurable',
        'attribute_family_id' => $family->id,
    ]);

    $parent->super_attributes()->attach($axis->id);

    $variant = Product::factory()->create([
        'sku'                 => $parent->sku.'-green',
        'parent_id'           => $parent->id,
        'attribute_family_id' => $family->id,
        'values'              => ['common' => [$axis->code => 'green']],
    ]);

    $importer = resolve(Importer::class);

    foreach ([
        'typeFamilyAttributes'       => ['simple' => [$family->code => collect([$axis])]],
        'typeFamilyAttributesByCode' => [],
        'attributeScopeCache'        => [],
        'attributeFamiliesByCode'    => [$family->code => $family],
        'channelsAndLocales'         => ['default' => ['en_US']],
        'import'                     => blankImportJob(),
    ] as $property => $value) {
        (new ReflectionProperty(Importer::class, $property))->setValue($importer, $value);
    }

    $products = [];

    $importer->prepareProducts([
        'sku'              => $variant->sku,
        'type'             => 'simple',
        'attribute_family' => $family->code,
        'channel'          => 'default',
        'locale'           => 'en_US',
        $axis->code        => null,
    ], $products, true);

    expect($products['update'][$variant->sku]['values']['common'][$axis->code])->toBe('green');
});

/**
 * Validate a variant group row.
 *
 * @param  Closure(string, string): array<string, ?string>  $cells
 * @return array{0: bool, 1: list<string>, 2: string}
 */
function validateGroupRow(Closure $cells, bool $clearBlanks = true): array
{
    $family = AttributeFamily::factory()->create();
    $color = blankImportAttribute('select');
    $size = blankImportAttribute('select');

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'st_'.Str::random(8),
        'name'                => 'Group row',
        'levels'              => 2,
    ]);

    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $color->id, 'level' => 'level_1', 'position' => 0],
        ['variant_structure_id' => $structure->id, 'attribute_id' => $size->id, 'level' => 'level_2', 'position' => 0],
    ]);

    $parent = Product::factory()->create([
        'sku'                  => 'blank-'.Str::random(8),
        'type'                 => 'configurable',
        'attribute_family_id'  => $family->id,
        'variant_structure_id' => $structure->id,
    ]);

    $importer = resolve(Importer::class);
    $errors = new Error;

    $importer->setErrorHelper($errors);

    foreach ([
        'typeFamilyAttributes'       => ['variant_group' => [$family->code => collect()]],
        'typeFamilyAttributesByCode' => [],
        'attributeFamiliesByCode'    => [$family->code => $family],
        'channelsAndLocales'         => ['default' => ['en_US']],
        'import'                     => blankImportJob($clearBlanks, ['action' => 'append']),
    ] as $property => $value) {
        (new ReflectionProperty(Importer::class, $property))->setValue($importer, $value);
    }

    $valid = $importer->validateRow($cells($color->code, $size->code) + [
        'sku'              => $parent->sku.'-green',
        'type'             => 'variant_group',
        'parent'           => $parent->sku,
        'attribute_family' => $family->code,
        'channel'          => 'default',
        'locale'           => 'en_US',
    ], 1);

    return [$valid, array_keys($errors->getAllErrorsGroupedByCode()), $color->code];
}

it('rejects a variant group row whose axis cell is blank', function (): void {
    [$valid, $codes] = validateGroupRow(fn (string $color, string $size): array => [$color => null, $size => null]);

    expect($valid)->toBeFalse()
        ->and($codes)->toBe([Importer::ERROR_NOT_FOUND_VARIANT_CONFIGURABLE_ATTRIBUTE]);
});

it('accepts a blank axis cell when the option is off', function (): void {
    [$valid] = validateGroupRow(fn (string $color, string $size): array => [$color => null, $size => null], clearBlanks: false);

    expect($valid)->toBeTrue();
});

it('accepts a variant group row that leaves only the lower level axis blank', function (): void {
    [$valid] = validateGroupRow(fn (string $color, string $size): array => [$color => 'green', $size => null]);

    expect($valid)->toBeTrue();
});

it('accepts a variant group row whose file has no axis column', function (): void {
    [$valid] = validateGroupRow(fn (): array => []);

    expect($valid)->toBeTrue();
});
