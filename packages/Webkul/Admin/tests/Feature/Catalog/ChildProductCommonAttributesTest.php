<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Admin\Http\Controllers\Catalog\ProductController;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Core\Models\Locale;
use Webkul\Measurement\Models\AttributeMeasurement;
use Webkul\Measurement\Models\MeasurementFamily;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAxis;
use Webkul\Product\Repositories\ProductRepository;

uses(DatabaseTransactions::class);

beforeEach(fn () => ensureDefaultChannelCarriesBothLocales());

function ensureDefaultChannelCarriesBothLocales(): void
{
    Locale::whereIn('code', ['de_DE', 'en_US'])->update(['status' => 1]);

    $channel = core()->getDefaultChannel();

    $channel->locales()->syncWithoutDetaching(
        Locale::whereIn('code', ['de_DE', 'en_US'])->pluck('id')->all()
    );

    $channel->unsetRelation('locales');
}

function authorInLocale(string $code): void
{
    auth()->guard('admin')->user()->forceFill([
        'catalog_locale_id' => Locale::where('code', $code)->value('id'),
    ])->save();
}

function issue1202Fixture(): array
{
    $axisCode = 'axis_'.Str::random(8);
    $commonCode = 'cmn_'.Str::random(8);
    $localisedCode = 'loc_'.Str::random(8);

    $axis = Attribute::factory()->create(['code' => $axisCode, 'type' => 'select']);

    Attribute::factory()->create([
        'code'              => $commonCode,
        'type'              => 'text',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
    ]);

    Attribute::factory()->create([
        'code'              => $localisedCode,
        'type'              => 'text',
        'value_per_locale'  => 1,
        'value_per_channel' => 0,
    ]);

    $family = AttributeFamily::factory()->create();

    AttributeFamily::factory()->linkAttributeGroupToFamily($family);
    AttributeFamily::factory()->linkAttributesToFamily($family, Attribute::whereIn('code', [
        $axisCode,
        $commonCode,
        $localisedCode,
    ])->get());

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'vs_'.Str::random(8),
        'name'                => 'VS',
        'levels'              => 1,
    ]);

    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $axis->id, 'level' => 'level_1', 'position' => 0],
    ]);

    $configurable = app(ProductRepository::class)->create([
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'sku'                  => 'CFG-'.Str::random(8),
        'variant_structure_id' => $structure->id,
        'super_attributes'     => [$axisCode],
    ]);

    $configurable->values = [
        'common' => [
            'sku'       => $configurable->sku,
            $commonCode => 'PARENT-COMMON-VALUE',
        ],
        'locale_specific' => [
            'en_US' => [$localisedCode => 'PARENT-EN-US-VALUE'],
        ],
    ];

    $configurable->save();

    $child = $configurable->getTypeInstance()->createVariant($configurable, $configurable->super_attributes, [
        'parent_id' => $configurable->id,
        'sku'       => $configurable->sku.'-v1',
        'values'    => ['common' => [$axisCode => $axis->options->first()->code]],
    ]);

    return [
        'configurable'  => $configurable->fresh(),
        'child'         => Product::find($child->id),
        'axisCode'      => $axisCode,
        'commonCode'    => $commonCode,
        'localisedCode' => $localisedCode,
    ];
}

function invokeVariantFieldLocks(Product $product): ?array
{
    $controller = app(ProductController::class);

    $method = new ReflectionMethod($controller, 'buildVariantFieldLocks');
    $method->setAccessible(true);

    return $method->invoke($controller, $product);
}

function renderedLocaleOf(string $content): ?string
{
    preg_match('/name="locale" value="([^"]*)"/', $content, $matches);

    return $matches[1] ?? null;
}

function renderedLocaleBucketFor(string $content, string $attributeCode): ?string
{
    preg_match('/values\[locale_specific\]\[([a-zA-Z_]+)\]\['.preg_quote($attributeCode, '/').'\]/', $content, $matches);

    return $matches[1] ?? null;
}

function rendersControlValue(string $content, string $value): bool
{
    return str_contains($content, 'value="'.$value.'"');
}

describe('storage and ancestor resolution', function () {
    it('never writes the inherited values onto the child row', function () {
        $this->loginAsAdmin();

        $fixture = issue1202Fixture();

        $parentValues = json_decode(DB::table('products')->where('id', $fixture['configurable']->id)->value('values'), true);
        $childValues = json_decode(DB::table('products')->where('id', $fixture['child']->id)->value('values'), true);

        expect($parentValues['common'][$fixture['commonCode']])->toBe('PARENT-COMMON-VALUE')
            ->and($parentValues['locale_specific']['en_US'][$fixture['localisedCode']])->toBe('PARENT-EN-US-VALUE')
            ->and($childValues['common'])->not->toHaveKey($fixture['commonCode'])
            ->and($childValues)->not->toHaveKey('locale_specific');
    });

    it('resolves both inherited values through the ancestor chain on the child', function () {
        $this->loginAsAdmin();

        $fixture = issue1202Fixture();

        $resolved = $fixture['child']->resolvedValues();

        expect($resolved['common'][$fixture['commonCode']])->toBe('PARENT-COMMON-VALUE')
            ->and($resolved['locale_specific']['en_US'][$fixture['localisedCode']])->toBe('PARENT-EN-US-VALUE');
    });
});

describe('catalog locale diverging from the locale the page renders in', function () {
    it('reads the inherited locks under the catalog locale the fields are rendered in', function () {
        $this->loginAsAdmin();

        authorInLocale('de_DE');

        $fixture = issue1202Fixture();

        $locks = invokeVariantFieldLocks($fixture['child']);

        expect(core()->getRequestedLocaleCode())->toBe('de_DE')
            ->and(core()->getRequestedLocale()?->code)->toBe('de_DE')
            ->and($locks['locks'][$fixture['commonCode']]['value'])->toBe('PARENT-COMMON-VALUE')
            ->and($locks['locks'][$fixture['localisedCode']]['value'])->toBeNull();
    });

    it('drops the inherited locale scoped field on the child edit page but keeps the common scoped one', function () {
        $this->loginAsAdmin();

        authorInLocale('de_DE');

        $fixture = issue1202Fixture();

        $content = $this->get(route('admin.catalog.products.edit', $fixture['child']->id))
            ->assertOk()
            ->getContent();

        expect(renderedLocaleOf($content))->toBe('de_DE')
            ->and(renderedLocaleBucketFor($content, $fixture['localisedCode']))->toBe('de_DE')
            ->and(rendersControlValue($content, 'PARENT-COMMON-VALUE'))->toBeTrue()
            ->and(rendersControlValue($content, 'PARENT-EN-US-VALUE'))->toBeFalse();
    });

    it('still renders the parent its own locale scoped value under the same divergence', function () {
        $this->loginAsAdmin();

        authorInLocale('de_DE');

        $fixture = issue1202Fixture();

        $content = $this->get(route('admin.catalog.products.edit', $fixture['configurable']->id))
            ->assertOk()
            ->getContent();

        expect(rendersControlValue($content, 'PARENT-COMMON-VALUE'))->toBeTrue()
            ->and(rendersControlValue($content, 'PARENT-EN-US-VALUE'))->toBeFalse();
    });

    it('renders every inherited value once the catalog locale matches the authoring locale', function () {
        $this->loginAsAdmin();

        authorInLocale('en_US');

        $fixture = issue1202Fixture();

        $content = $this->get(route('admin.catalog.products.edit', $fixture['child']->id))
            ->assertOk()
            ->getContent();

        expect(rendersControlValue($content, 'PARENT-COMMON-VALUE'))->toBeTrue()
            ->and(rendersControlValue($content, 'PARENT-EN-US-VALUE'))->toBeTrue();
    });
});

function twoLevelVariantGroupFixture(): array
{
    $colorCode = 'color_'.Str::random(8);
    $sizeCode = 'size_'.Str::random(8);

    $color = Attribute::factory()->create(['code' => $colorCode, 'type' => 'select']);
    $size = Attribute::factory()->create(['code' => $sizeCode, 'type' => 'select']);

    $family = AttributeFamily::factory()->create();

    AttributeFamily::factory()->linkAttributeGroupToFamily($family);
    AttributeFamily::factory()->linkAttributesToFamily($family, Attribute::whereIn('code', [
        $colorCode,
        $sizeCode,
    ])->get());

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'vs_'.Str::random(8),
        'name'                => 'VS',
        'levels'              => 2,
    ]);

    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $color->id, 'level' => 'level_1', 'position' => 0],
        ['variant_structure_id' => $structure->id, 'attribute_id' => $size->id, 'level' => 'level_2', 'position' => 0],
    ]);

    $configurable = app(ProductRepository::class)->create([
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'sku'                  => 'CFG2-'.Str::random(8),
        'variant_structure_id' => $structure->id,
        'super_attributes'     => [$colorCode, $sizeCode],
    ]);

    $group = $configurable->getTypeInstance()->createVariantGroup($configurable, [
        'sku'               => $configurable->sku.'-RED',
        'group_axis_code'   => $colorCode,
        'group_axis_option' => 'red',
    ]);

    return [
        'configurable' => $configurable->fresh(),
        'group'        => $group->fresh(),
        'colorCode'    => $colorCode,
        'sizeCode'     => $sizeCode,
    ];
}

function measurementVariantGroupFixture(): array
{
    $colorCode = 'color_'.Str::random(8);
    $sizeCode = 'size_'.Str::random(8);
    $weightCode = 'weight_'.Str::random(8);

    $color = Attribute::factory()->create(['code' => $colorCode, 'type' => 'select']);
    $size = Attribute::factory()->create(['code' => $sizeCode, 'type' => 'select']);
    $weight = Attribute::factory()->create(['code' => $weightCode, 'type' => 'measurement']);

    $measurementFamily = MeasurementFamily::factory()->create([
        'code'  => 'weight_'.Str::random(8),
        'units' => [
            ['code' => 'KILOGRAM', 'labels' => ['en_US' => 'Kilogram']],
            ['code' => 'GRAM', 'labels' => ['en_US' => 'Gram']],
        ],
    ]);

    AttributeMeasurement::create([
        'attribute_id' => $weight->id,
        'family_code'  => $measurementFamily->code,
        'unit_code'    => 'KILOGRAM',
    ]);

    $family = AttributeFamily::factory()->create();

    AttributeFamily::factory()->linkAttributeGroupToFamily($family);
    AttributeFamily::factory()->linkAttributesToFamily($family, Attribute::whereIn('code', [
        $colorCode,
        $sizeCode,
        $weightCode,
    ])->get());

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'vs_'.Str::random(8),
        'name'                => 'VS',
        'levels'              => 2,
    ]);

    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $color->id, 'level' => 'level_1', 'position' => 0],
        ['variant_structure_id' => $structure->id, 'attribute_id' => $size->id, 'level' => 'level_2', 'position' => 0],
    ]);

    $configurable = app(ProductRepository::class)->create([
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'sku'                  => 'CFG3-'.Str::random(8),
        'variant_structure_id' => $structure->id,
        'super_attributes'     => [$colorCode, $sizeCode],
    ]);

    $configurable->values = [
        'common' => [
            'sku'       => $configurable->sku,
            $weightCode => ['value' => '12', 'unit' => 'KILOGRAM'],
        ],
    ];

    $configurable->save();

    $group = $configurable->getTypeInstance()->createVariantGroup($configurable, [
        'sku'               => $configurable->sku.'-RED',
        'group_axis_code'   => $colorCode,
        'group_axis_option' => 'red',
    ]);

    return [
        'configurable' => $configurable->fresh(),
        'group'        => $group->fresh(),
        'weight'       => $weight,
        'weightCode'   => $weightCode,
    ];
}

describe('a locked control the switch does not render itself', function () {
    it('renders a locked measurement control inside the disabled fieldset so it is not submitted', function () {
        $this->loginAsAdmin();

        $fixture = measurementVariantGroupFixture();

        $locks = invokeVariantFieldLocks($fixture['group']);

        expect($locks['locks'])->toHaveKey($fixture['weightCode']);

        $html = Blade::render(
            '<x-admin::products.dynamic-attribute-fields :fields="$fields" :field-values="$fieldValues" :locked-fields="$lockedFields" />',
            [
                'fields'       => collect([$fixture['weight']]),
                'fieldValues'  => $fixture['group']->values,
                'lockedFields' => $locks['locks'],
            ]
        );

        $fieldsetOpensAt = strpos($html, '<fieldset disabled');
        $fieldsetClosesAt = strpos($html, '</fieldset>');
        $valueInputAt = strpos($html, 'name="values[common]['.$fixture['weightCode'].'][value]"');
        $unitInputAt = strpos($html, 'name="values[common]['.$fixture['weightCode'].'][unit]"');

        expect($fieldsetOpensAt)->not->toBeFalse()
            ->and($fieldsetClosesAt)->not->toBeFalse()
            ->and($valueInputAt)->not->toBeFalse()
            ->and($unitInputAt)->not->toBeFalse()
            ->and($fieldsetOpensAt)->toBeLessThan($valueInputAt)
            ->and($fieldsetOpensAt)->toBeLessThan($unitInputAt)
            ->and($valueInputAt)->toBeLessThan($fieldsetClosesAt)
            ->and($unitInputAt)->toBeLessThan($fieldsetClosesAt);
    });
});

describe('own-axis attribute is never locked at the node that owns it', function () {
    it('does not lock a variant_group\'s own axis attribute', function () {
        $this->loginAsAdmin();

        $fixture = twoLevelVariantGroupFixture();

        $locks = invokeVariantFieldLocks($fixture['group']);

        expect($locks['locks'])->not->toHaveKey($fixture['colorCode'])
            ->and($locks['hidden'])->not->toContain($fixture['colorCode']);
    });

    it('still locks the deeper axis attribute a variant_group does not own', function () {
        $this->loginAsAdmin();

        $fixture = twoLevelVariantGroupFixture();

        $locks = invokeVariantFieldLocks($fixture['group']);

        expect($locks['hidden'])->toContain($fixture['sizeCode']);
    });
});

describe('no catalog locale set, the trigger the issue was reported under', function () {
    it('documents how the catalog locale resolves against the locale the page renders in', function () {
        $admin = $this->loginAsAdmin();

        expect($admin->catalog_locale_id)->toBeNull();

        $channel = core()->getDefaultChannel();

        expect($channel->locales()->pluck('code')->all())->toContain('en_US')
            ->and($channel->locales()->pluck('code')->all())->toContain('de_DE');
    });

    it('renders every inherited value when the catalog locale resolves to the configured application locale', function () {
        $this->loginAsAdmin();

        $fixture = issue1202Fixture();

        $content = $this->get(route('admin.catalog.products.edit', $fixture['child']->id))
            ->assertOk()
            ->getContent();

        expect(core()->getRequestedLocaleCode())->toBe(core()->getRequestedLocale()?->code)
            ->and(rendersControlValue($content, 'PARENT-COMMON-VALUE'))->toBeTrue()
            ->and(rendersControlValue($content, 'PARENT-EN-US-VALUE'))->toBeTrue();
    });

    it('uses the configured catalog locale regardless of channel locale order', function (array $codes) {
        config(['app.locale' => 'en_US']);
        $this->loginAsAdmin();

        $channel = core()->getDefaultChannel();
        $locales = $channel->locales->keyBy('code');
        $channel->setRelation('locales', collect($codes)->map(fn (string $code) => $locales->get($code)));

        expect(core()->getRequestedLocaleCode())->toBe('en_US')
            ->and(core()->getRequestedLocale()?->code)->toBe('en_US');
    })->with([
        'German first'  => [['de_DE', 'en_US']],
        'English first' => [['en_US', 'de_DE']],
    ]);
});
