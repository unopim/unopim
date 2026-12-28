<?php

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Admin\DataGrids\Catalog\ProductDataGrid;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Completeness\Services\ScoreThresholds;
use Webkul\Product\Contracts\ListingView;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\ListingViews\ListingViewRegistry;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAxis;
use Webkul\Product\Repositories\ProductRepository;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config(['elasticsearch.enabled' => false]);
});

class VariantLevelsSubModelView implements ListingView
{
    /**
     * Return the test view label.
     */
    public function label(): string
    {
        return 'Sub-models';
    }

    /**
     * Describe the test view.
     */
    public function hint(): string
    {
        return 'Variant groups only';
    }

    /**
     * Restrict the database query to variant groups.
     */
    public function applyToDatabase(Builder $query, string $table): void
    {
        $query->where("$table.type", ProductType::VariantGroup->value);
    }

    /**
     * Match variant groups in Elasticsearch.
     */
    public function elasticSearchClause(): array
    {
        return ['terms' => ['type' => [ProductType::VariantGroup->value]]];
    }
}

/**
 * Model -> sub-model -> variant, a variant directly under the model, and a standalone simple product.
 */
function variantLevelsFixture(): array
{
    $prefix = 'VLV'.Str::upper(Str::random(8));
    $colorCode = 'color_'.Str::random(8);
    $sizeCode = 'size_'.Str::random(8);

    $color = Attribute::factory()->create(['code' => $colorCode, 'type' => 'select']);
    $size = Attribute::factory()->create(['code' => $sizeCode, 'type' => 'select']);

    $family = AttributeFamily::factory()->create(['code' => 'fam_'.Str::random(8)]);

    AttributeFamily::factory()->linkAttributeGroupToFamily($family);
    AttributeFamily::factory()->linkAttributesToFamily($family, Attribute::whereIn('code', [$colorCode, $sizeCode])->get());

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

    $productRepository = app(ProductRepository::class);

    $model = $productRepository->create([
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'sku'                  => $prefix.'-MODEL',
        'variant_structure_id' => $structure->id,
        'super_attributes'     => [$colorCode, $sizeCode],
    ]);

    $type = $model->getTypeInstance();

    $colorOption = $color->options->first()->code;
    $sizeOption = $size->options->first()->code;

    $subModel = $type->createVariantGroup($model, [
        'group_axis_code'   => $colorCode,
        'group_axis_option' => $colorOption,
        'group_values'      => [],
        'sku'               => $prefix.'-SUB',
    ]);

    $variant = $type->createVariant($model, $model->super_attributes, [
        'parent_id' => $subModel->id,
        'sku'       => $prefix.'-SUB-VAR',
        'values'    => ['common' => [$sizeCode => $sizeOption]],
    ]);

    $directVariant = $type->createVariant($model, [$color], [
        'parent_id' => $model->id,
        'sku'       => $prefix.'-DIRECT',
        'values'    => ['common' => [$colorCode => $colorOption]],
    ]);

    $simple = $productRepository->create([
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => $family->id,
        'sku'                 => $prefix.'-SIMPLE',
    ]);

    return [
        'prefix'        => $prefix,
        'model'         => $model->fresh(),
        'subModel'      => $subModel->fresh(),
        'variant'       => $variant->fresh(),
        'directVariant' => $directVariant->fresh(),
        'simple'        => $simple->fresh(),
    ];
}

/**
 * Collect the fixture product IDs.
 */
function variantLevelsIds(array $fixture): array
{
    return collect(['model', 'subModel', 'variant', 'directVariant', 'simple'])
        ->map(fn (string $key): int => $fixture[$key]->id)
        ->all();
}

/**
 * Render the requested product grid records.
 */
function variantLevelsGrid(array $parameters): array
{
    request()->replace(['managedColumns' => ['product_id', 'sku', 'type', 'variant_count']] + $parameters);

    $grid = app(ProductDataGrid::class);

    $grid->prepare();

    return json_decode(json_encode($grid->formatData()['records']), true);
}

/**
 * Find a fixture record in the grid response.
 */
function variantLevelsRecord(array $records, int $productId): array
{
    $record = collect($records)->firstWhere('product_id', $productId);

    expect($record)->not->toBeNull();

    return $record;
}

/**
 * List product IDs matching the requested filters.
 */
function variantLevelsFilteredIds(array $fixture, array $filters): array
{
    $records = variantLevelsGrid([
        'filters'    => ['sku' => [$fixture['prefix']]] + $filters,
        'pagination' => ['page' => 1, 'per_page' => 50],
    ]);

    return collect($records)->pluck('product_id')->map(fn (int|string $id): int => (int) $id)->sort()->values()->all();
}

/**
 * Sort the IDs of named fixture products.
 */
function variantLevelsSortedIds(array $fixture, array $keys): array
{
    return collect($keys)->map(fn (string $key): int => $fixture[$key]->id)->sort()->values()->all();
}

it('shows the parent chain under the SKU of a variant and leaves top-level SKUs alone', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    $records = variantLevelsGrid(['productIds' => variantLevelsIds($fixture)]);

    $variant = variantLevelsRecord($records, $fixture['variant']->id);

    expect($variant['sku'])->toBe($fixture['variant']->sku)
        ->and($variant['sku_lineage'])->toBe($fixture['model']->sku.' / '.$fixture['subModel']->sku)
        ->and(variantLevelsRecord($records, $fixture['directVariant']->id)['sku_lineage'])->toBe($fixture['model']->sku)
        ->and(variantLevelsRecord($records, $fixture['subModel']->id)['sku_lineage'])->toBe($fixture['model']->sku)
        ->and(variantLevelsRecord($records, $fixture['model']->id)['sku_lineage'])->toBeNull()
        ->and(variantLevelsRecord($records, $fixture['simple']->id)['sku_lineage'])->toBeNull()
        ->and($variant)->not->toHaveKey('grandparent');
});

it('skips the variant count queries when the column is hidden', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    request()->replace(['managedColumns' => ['product_id', 'sku'], 'productIds' => variantLevelsIds($fixture)]);

    $grid = app(ProductDataGrid::class);

    $grid->prepare();

    DB::enableQueryLog();

    $grid->formatData();

    $summaryQueries = collect(DB::getQueryLog())
        ->filter(fn (array $entry): bool => str_contains($entry['query'], 'avg_completeness_score'))
        ->count();

    DB::disableQueryLog();

    expect($summaryQueries)->toBe(0);
});

it('counts the sellable variants of a model and a sub-model', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    $records = variantLevelsGrid(['productIds' => variantLevelsIds($fixture)]);

    expect(strip_tags(variantLevelsRecord($records, $fixture['model']->id)['variant_count']))->toBe('2 variants')
        ->and(strip_tags(variantLevelsRecord($records, $fixture['subModel']->id)['variant_count']))->toBe('1 variant')
        ->and(variantLevelsRecord($records, $fixture['variant']->id)['variant_count'])->toBe('')
        ->and(variantLevelsRecord($records, $fixture['directVariant']->id)['variant_count'])->toBe('')
        ->and(variantLevelsRecord($records, $fixture['simple']->id)['variant_count'])->toBe('');
});

it('shows how many variants are complete when completeness is tracked', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    DB::table('products')->where('id', $fixture['variant']->id)->update(['avg_completeness_score' => 100]);
    DB::table('products')->where('id', $fixture['directVariant']->id)->update(['avg_completeness_score' => 40]);

    $records = variantLevelsGrid(['productIds' => variantLevelsIds($fixture)]);

    $modelCell = variantLevelsRecord($records, $fixture['model']->id)['variant_count'];
    $subModelCell = variantLevelsRecord($records, $fixture['subModel']->id)['variant_count'];

    expect(strip_tags($modelCell))->toBe('1/2')
        ->and($modelCell)->toContain('pill-medium')
        ->toContain(e(trans('admin::app.catalog.products.index.datagrid.variants-complete', ['complete' => 1, 'total' => 2])))
        ->and(strip_tags($subModelCell))->toBe('1/1')
        ->and($subModelCell)->toContain('pill-high');
});

it('counts a variant as complete from the configured green threshold', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    $greenFrom = (int) app(ScoreThresholds::class)->greenFrom();

    DB::table('products')->whereIn('id', [$fixture['variant']->id, $fixture['directVariant']->id])->update(['avg_completeness_score' => $greenFrom]);

    $records = variantLevelsGrid(['productIds' => variantLevelsIds($fixture)]);

    $modelCell = variantLevelsRecord($records, $fixture['model']->id)['variant_count'];

    expect(strip_tags($modelCell))->toBe('2/2')
        ->and($modelCell)->toContain('pill-high')
        ->and(app(ProductRepository::class)->getVariantSummaries([$fixture['model']->id], $greenFrom)[$fixture['model']->id]['complete'])->toBe(2)
        ->and(app(ProductRepository::class)->getVariantSummaries([$fixture['model']->id], $greenFrom + 1)[$fixture['model']->id]['complete'])->toBe(0);
});

it('colours the variant pill red when no variant is complete', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    DB::table('products')->whereIn('id', [$fixture['variant']->id, $fixture['directVariant']->id])->update(['avg_completeness_score' => 20]);

    $records = variantLevelsGrid(['productIds' => variantLevelsIds($fixture)]);

    $modelCell = variantLevelsRecord($records, $fixture['model']->id)['variant_count'];

    expect(strip_tags($modelCell))->toBe('0/2')
        ->and($modelCell)->toContain('pill-low');
});

it('links the variant count as text when completeness is not tracked', function (bool $elastic): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    $records = variantLevelsGrid(['productIds' => variantLevelsIds($fixture)]);

    $cell = variantLevelsRecord($records, $fixture['model']->id)['variant_count'];

    expect(strip_tags($cell))->toBe(trans_choice('admin::app.catalog.products.index.datagrid.variants-count', 2, ['count' => 2]))
        ->and($cell)->toContain('text-primary-600')
        ->not->toContain('pill-')
        ->and(strip_tags(variantLevelsRecord($records, $fixture['subModel']->id)['variant_count']))
        ->toBe(trans_choice('admin::app.catalog.products.index.datagrid.variants-count', 1, ['count' => 1]));
})->with([true, false]);

it('links the variant count to exactly the variants it counts', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    $records = variantLevelsGrid(['productIds' => variantLevelsIds($fixture)]);

    $index = route('admin.catalog.products.index');

    $modelCell = html_entity_decode(variantLevelsRecord($records, $fixture['model']->id)['variant_count']);
    $subModelCell = html_entity_decode(variantLevelsRecord($records, $fixture['subModel']->id)['variant_count']);

    config(['elasticsearch.enabled' => $elastic]);

    expect($modelCell)->toContain($index.'?filters[parent][]='.rawurlencode($fixture['model']->sku)
        .'&filters[listing_view][]=sellable')
        ->and($subModelCell)->toContain($index.'?filters[parent][]='.rawurlencode($fixture['subModel']->sku).'&filters[listing_view][]=sellable')
        ->and(variantLevelsFilteredIds($fixture, [
            'parent'       => [$fixture['model']->sku],
            'listing_view' => ['sellable'],
        ]))->toBe(variantLevelsSortedIds($fixture, ['variant', 'directVariant']));
})->with([true, false]);

it('leaves variant counts out of the default grid', function (): void {
    $this->loginAsAdmin();
    request()->replace([]);
    $grid = app(ProductDataGrid::class);
    $grid->prepare();

    expect(collect($grid->formatData()['columns'])->pluck('index'))->not->toContain('variant_count');
});

it('loads the variant counts of a page in a fixed number of queries', function (): void {
    $fixture = variantLevelsFixture();

    DB::enableQueryLog();

    $summaries = app(ProductRepository::class)->getVariantSummaries([
        $fixture['model']->id,
        $fixture['subModel']->id,
        $fixture['simple']->id,
    ]);

    $queries = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($queries)->toBe(2)
        ->and($summaries[$fixture['model']->id]['total'])->toBe(2)
        ->and($summaries[$fixture['subModel']->id]['total'])->toBe(1)
        ->and($summaries)->not->toHaveKey($fixture['simple']->id);
});

it('returns no variant counts without running a query for an empty page', function (): void {
    DB::enableQueryLog();

    $summaries = app(ProductRepository::class)->getVariantSummaries([]);

    $queries = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($summaries)->toBe([])->and($queries)->toBe(0);
});

it('shows only models and standalone simple products on the top level view', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    expect(variantLevelsFilteredIds($fixture, ['listing_view' => ['top_level']]))
        ->toBe(variantLevelsSortedIds($fixture, ['model', 'simple']));
});

it('shows only variants and standalone simple products on the sellable view', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    expect(variantLevelsFilteredIds($fixture, ['listing_view' => ['sellable']]))
        ->toBe(variantLevelsSortedIds($fixture, ['variant', 'directVariant', 'simple']));
});

it('combines both views when both are selected', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    expect(variantLevelsFilteredIds($fixture, ['listing_view' => ['top_level', 'sellable']]))
        ->toBe(variantLevelsSortedIds($fixture, ['model', 'variant', 'directVariant', 'simple']));
});

it('ignores an unknown view value instead of failing', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    expect(variantLevelsFilteredIds($fixture, ['listing_view' => ['everything']]))
        ->toBe(variantLevelsSortedIds($fixture, ['model', 'subModel', 'variant', 'directVariant', 'simple']));
});

it('lets a package register its own display view', function (): void {
    $this->loginAsAdmin();

    config(['product_listing_views.sub_models' => VariantLevelsSubModelView::class]);

    $fixture = variantLevelsFixture();

    request()->replace(['managedColumns' => ['sku', 'variant_count']]);

    $grid = app(ProductDataGrid::class);

    $grid->prepare();

    $options = collect(json_decode(json_encode($grid->formatData()['columns']), true))
        ->firstWhere('index', 'listing_view')['options']['params']['options'];

    expect(array_column($options, 'value'))->toBe(['', 'top_level', 'sellable', 'sub_models'])
        ->and(end($options)['label'])->toBe('Sub-models')
        ->and(variantLevelsFilteredIds($fixture, ['listing_view' => ['sub_models']]))
        ->toBe(variantLevelsSortedIds($fixture, ['subModel']));
});

it('filters by a sub-model SKU as the parent', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    expect(variantLevelsFilteredIds($fixture, ['parent' => [$fixture['subModel']->sku]]))
        ->toBe(variantLevelsSortedIds($fixture, ['variant']));
});

it('still filters by a model SKU as the parent', function (): void {
    $this->loginAsAdmin();

    $fixture = variantLevelsFixture();

    expect(variantLevelsFilteredIds($fixture, ['parent' => [$fixture['model']->sku]]))
        ->toBe(variantLevelsSortedIds($fixture, ['subModel', 'directVariant']));
});

it('offers the view switch in the toolbar and the variants column on the product grid', function (): void {
    $this->loginAsAdmin();

    request()->replace(['managedColumns' => ['sku', 'variant_count']]);

    $grid = app(ProductDataGrid::class);

    $grid->prepare();

    $data = $grid->formatData();

    $columns = collect(json_decode(json_encode($data['columns']), true))->keyBy('index');

    expect($columns)->toHaveKeys(['listing_view', 'variant_count'])
        ->and($columns['listing_view']['visible'])->toBeFalse()
        ->and($columns['listing_view']['filterable'])->toBeTrue()
        ->and($columns['listing_view']['in_toolbar'])->toBeTrue()
        ->and(array_column($columns['listing_view']['options']['params']['options'], 'value'))->toBe(['', 'top_level', 'sellable'])
        ->and($columns['variant_count']['filterable'])->toBeFalse()
        ->and($columns['variant_count']['sortable'])->toBeFalse()
        ->and($columns['sku']['subtitle'])->toBe('sku_lineage')
        ->and($data['meta']['default_filters'])->not->toContain('listing_view')
        ->and($columns['sku']['in_toolbar'])->toBeFalse();
});

it('lists the variants column in manage columns', function (): void {
    $this->loginAsAdmin();

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->json('GET', route('admin.datagrid.available_columns', [
            'entityName' => 'attributes',
            'source'     => 'product',
        ]))
        ->assertOk()
        ->assertJsonFragment([
            'code'  => 'variant_count',
            'label' => trans('admin::app.catalog.products.index.datagrid.variants'),
        ]);
});

it('keeps plugin listing views within one request scope', function (): void {
    config(['product_listing_views.sub_models' => VariantLevelsSubModelView::class]);

    $first = app(ListingViewRegistry::class)->get('sub_models');

    expect($first)->toBeInstanceOf(VariantLevelsSubModelView::class)
        ->and(app(ListingViewRegistry::class)->get('sub_models'))->toBe($first);

    app()->forgetScopedInstances();

    expect(app(ListingViewRegistry::class)->get('sub_models'))->not->toBe($first);
});
