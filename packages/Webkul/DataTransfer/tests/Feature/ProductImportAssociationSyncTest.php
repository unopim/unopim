<?php

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Core\Models\Locale;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackBatch;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Create a product with an English and German value for one per-locale attribute.
 *
 * @return array{0: Product, 1: AttributeFamily, 2: Attribute}
 */
function importLocaleAssociationProduct(): array
{
    Locale::where('code', 'de_DE')->update(['status' => 1]);

    DB::table('channel_locales')->insertOrIgnore([
        'channel_id' => core()->getDefaultChannel()->id,
        'locale_id'  => Locale::where('code', 'de_DE')->value('id'),
    ]);

    $family = AttributeFamily::where('code', 'default')->firstOrFail();

    $attribute = Attribute::factory()->create([
        'type'              => 'text',
        'value_per_locale'  => true,
        'value_per_channel' => false,
    ]);

    $family->attributeFamilyGroupMappings->firstOrFail()->customAttributes()->attach($attribute);

    $product = Product::factory()->simple()->create();

    $values = $product->values ?? [];
    $values['common']['sku'] = $product->sku;
    $values['locale_specific']['en_US'][$attribute->code] = 'English';
    $values['locale_specific']['de_DE'][$attribute->code] = 'Alt';

    DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

    return [$product->fresh(), $family, $attribute];
}

/**
 * Closes the last unsynced association write path: the product bulk
 * importer (`saveProducts()` -> `bulkInsertProducts()`/`bulkUpdateProducts()`)
 * writes the legacy `values['associations']` JSON via raw `DB::table('products')`
 * writes, bypassing Eloquent entirely — so nothing mirrors it into the
 * `product_associations` link table like admin/API/copy already do.
 *
 * Drives the importer's public `saveProducts()` choke point directly (the
 * brief's fallback for a heavy job-track/batch harness), with a `$products`
 * payload shaped exactly like `prepareProducts()`/`prepareOtherSections()`
 * produce, to prove the sync now happens after the bulk DB write.
 */
describe('Product import association link-table sync', function () {
    beforeEach(function () {
        $this->loginAsAdmin();
    });

    it('syncs legacy up_sells associations from a bulk product import into the link table', function () {
        $upSellA = Product::factory()->withInitialValues()->create();
        $upSellB = Product::factory()->withInitialValues()->create();

        $sku = 'IMPORT-ASSOC-'.uniqid();

        $familyId = AttributeFamily::where('code', 'default')->value('id');

        $products = [
            'insert' => [
                $sku => [
                    'sku'                 => $sku,
                    'type'                => ProductType::Simple->value,
                    'parent_id'           => null,
                    'attribute_family_id' => $familyId,
                    'status'              => 1,
                    'created_at'          => now(),
                    'updated_at'          => now(),
                    'values'              => [
                        'common' => [
                            'sku' => $sku,
                        ],
                        'associations' => [
                            'up_sells' => [$upSellA->sku, $upSellB->sku],
                        ],
                    ],
                ],
            ],
        ];

        /** @var Importer $importer */
        $importer = app(Importer::class);

        $importer->saveProducts($products);

        $product = Product::where('sku', $sku)->first();

        expect($product)->not->toBeNull();

        expect($product->values['associations']['up_sells'] ?? null)
            ->toBe([$upSellA->sku, $upSellB->sku]);

        $upSellsCount = DB::table('product_associations')
            ->join('association_types', 'association_types.id', '=', 'product_associations.association_type_id')
            ->where('product_associations.product_id', $product->id)
            ->where('association_types.code', 'up_sells')
            ->count();

        expect($upSellsCount)->toBe(2);
    });

    it('updates one locale and supplied associations through the product import', function () {
        [$product, $family, $attribute] = importLocaleAssociationProduct();

        $oldRelated = Product::factory()->simple()->create();
        $newRelated = Product::factory()->simple()->create();

        app(ProductRepository::class)->update(['related_products' => [$oldRelated->sku]], $product->id);

        $track = JobTrack::factory()->create(['type' => 'import', 'action' => 'append']);

        $batch = JobTrackBatch::factory()->create([
            'job_track_id' => $track->id,
            'data'         => [[
                'sku'              => $product->sku,
                'type'             => ProductType::Simple->value,
                'attribute_family' => $family->code,
                'channel'          => 'default',
                'locale'           => 'de_DE',
                $attribute->code   => 'Deutsch',
                'related_products' => $newRelated->sku,
            ]],
        ]);

        expect(app(Importer::class)->setImport($track)->importBatch($batch))->toBeTrue();

        $fresh = $product->fresh();

        expect($fresh->values['locale_specific']['de_DE'][$attribute->code] ?? null)->toBe('Deutsch')
            ->and($fresh->values['locale_specific']['en_US'][$attribute->code] ?? null)->toBe('English');

        expect(DB::table('product_associations')
            ->join('association_types', 'association_types.id', '=', 'product_associations.association_type_id')
            ->where('product_associations.product_id', $product->id)
            ->where('association_types.code', 'related_products')
            ->pluck('product_associations.related_product_id')
            ->all()
        )->toBe([$newRelated->id]);
    });

    it('keeps link-table-only associations when the product import updates one locale', function () {
        [$product, $family, $attribute] = importLocaleAssociationProduct();

        $related = Product::factory()->simple()->create();

        app(ProductRepository::class)->update(['related_products' => [$related->sku]], $product->id);

        $values = $product->fresh()->values;
        unset($values['associations']);
        DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

        $track = JobTrack::factory()->create(['type' => 'import', 'action' => 'append']);

        $batch = JobTrackBatch::factory()->create([
            'job_track_id' => $track->id,
            'data'         => [[
                'sku'              => $product->sku,
                'type'             => ProductType::Simple->value,
                'attribute_family' => $family->code,
                'channel'          => 'default',
                'locale'           => 'de_DE',
                $attribute->code   => 'Deutsch',
            ]],
        ]);

        expect(app(Importer::class)->setImport($track)->importBatch($batch))->toBeTrue();

        $fresh = $product->fresh();

        expect($fresh->values['locale_specific']['de_DE'][$attribute->code] ?? null)->toBe('Deutsch')
            ->and($fresh->values['locale_specific']['en_US'][$attribute->code] ?? null)->toBe('English');

        expect(DB::table('product_associations')
            ->join('association_types', 'association_types.id', '=', 'product_associations.association_type_id')
            ->where('product_associations.product_id', $product->id)
            ->where('association_types.code', 'related_products')
            ->pluck('product_associations.related_product_id')
            ->all()
        )->toBe([$related->id]);
    });
});
