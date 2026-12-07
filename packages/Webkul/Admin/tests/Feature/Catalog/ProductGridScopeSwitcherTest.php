<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Webkul\Admin\DataGrids\Catalog\ProductDataGrid;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Core\Facades\ElasticSearch;
use Webkul\Core\Models\Channel;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

use function Pest\Laravel\get;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config(['elasticsearch.enabled' => false]);

    $this->loginAsAdmin();
});

/**
 * Create a product whose new text attribute holds a value only in the given channel.
 *
 * @return array{0: Product, 1: Attribute}
 */
function productWithChannelSpecificName(Channel $channel, string $value): array
{
    $attribute = Attribute::factory()->create([
        'code'              => 'nm_'.Str::lower(Str::random(8)),
        'type'              => 'text',
        'value_per_locale'  => 0,
        'value_per_channel' => 1,
    ]);

    $family = AttributeFamily::factory()->create(['code' => 'fam_'.Str::random(8)]);

    AttributeFamily::factory()->linkAttributeGroupToFamily($family);
    AttributeFamily::factory()->linkAttributesToFamily($family, collect([$attribute]));

    $product = app(ProductRepository::class)->create([
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => $family->id,
        'sku'                 => 'SCP-'.Str::random(8),
    ]);

    $product->values = [
        'common'           => ['sku' => $product->sku],
        'channel_specific' => [$channel->code => [$attribute->code => $value]],
    ];
    $product->save();

    return [$product, $attribute];
}

/**
 * Return one product's row from the product grid prepared with the given columns and scope.
 *
 * @param  array<int, string>  $columns
 * @param  array<string, string>  $scope
 * @return array<string, mixed>|null
 */
function scopedProductGridRecord(int $productId, array $columns, array $scope = []): ?array
{
    request()->replace([
        'managedColumns' => ['product_id', 'sku', ...$columns],
        'productIds'     => [$productId],
        ...$scope,
    ]);

    $grid = app(ProductDataGrid::class);

    $grid->prepare();

    $records = json_decode(json_encode($grid->formatData()['records']), true);

    return collect($records)->firstWhere('product_id', $productId);
}

it('passes every channel with its locales to the product grid scope switcher', function (): void {
    $channel = Channel::factory()->create(['code' => 'grid_'.Str::lower(Str::random(6))]);

    $response = get(route('admin.catalog.products.index'))->assertOk();

    preg_match('/scope-channels="([^"]*)"/', $response->getContent(), $matches);

    expect($matches)->not->toBeEmpty();

    $channels = collect(json_decode(html_entity_decode($matches[1]), true));

    $listed = $channels->firstWhere('code', $channel->code);

    expect($channels->pluck('code')->all())->toContain(core()->getDefaultChannelCode())
        ->and($listed)->not->toBeNull()
        ->and(collect($listed['locales'])->pluck('code')->sort()->values()->all())
        ->toBe($channel->locales->pluck('code')->sort()->values()->all());
});

it('renders the channel and locale switcher in the product grid toolbar', function (): void {
    $response = get(route('admin.catalog.products.index'))->assertOk();

    expect($response->getContent())->toContain('data-grid-scope-channel-option')
        ->and($response->getContent())->toContain('data-grid-scope-locale-option')
        ->and($response->getContent())->toContain(trans('admin::app.components.datagrid.toolbar.scope'))
        ->and($response->getContent())->toContain(trans('admin::app.components.datagrid.toolbar.channel'))
        ->and($response->getContent())->toContain(trans('admin::app.components.datagrid.toolbar.locale'));
});

it('shows channel specific values of the channel selected in the product grid', function (): void {
    $channel = Channel::factory()->create(['code' => 'grid_'.Str::lower(Str::random(6))]);

    [$product, $attribute] = productWithChannelSpecificName($channel, 'Kanal Name');

    $selected = scopedProductGridRecord($product->id, [$attribute->code], ['channel' => $channel->code]);

    $default = scopedProductGridRecord($product->id, [$attribute->code], ['channel' => core()->getDefaultChannelCode()]);

    expect($selected[$attribute->code] ?? null)->toBe('Kanal Name')
        ->and($default[$attribute->code] ?? null)->toBeEmpty();
});

it('opens the product edit page in the channel and locale selected in the product grid', function (): void {
    $product = app(ProductRepository::class)->create([
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => AttributeFamily::first()->id,
        'sku'                 => 'SCE-'.Str::random(8),
    ]);

    $channel = core()->getDefaultChannel();

    $locale = $channel->locales->first()->code;

    request()->replace([
        'managedColumns' => ['product_id', 'sku'],
        'productIds'     => [$product->id],
        'channel'        => $channel->code,
        'locale'         => $locale,
    ]);

    $grid = app(ProductDataGrid::class);

    $grid->prepare();

    $records = json_decode(json_encode($grid->formatData()['records']), true);

    $edit = collect(collect($records)->firstWhere('product_id', $product->id)['actions'] ?? [])->firstWhere('index', 'edit')['url'] ?? null;

    expect($edit)->toBe(route('admin.catalog.products.edit', [
        'id'      => $product->id,
        'channel' => $channel->code,
        'locale'  => $locale,
    ]));
});

it('duplicates a product in the channel and locale selected in the product grid', function (): void {
    $product = app(ProductRepository::class)->create([
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => AttributeFamily::first()->id,
        'sku'                 => 'SCD-'.Str::random(8),
    ]);

    $channel = core()->getDefaultChannel();

    $locale = $channel->locales->first()->code;

    $record = scopedProductGridRecord($product->id, [], ['channel' => $channel->code, 'locale' => $locale]);

    expect(collect($record['actions'] ?? [])->firstWhere('index', 'copy')['url'] ?? null)->toBe(route('admin.catalog.products.copy', [
        'id'      => $product->id,
        'channel' => $channel->code,
        'locale'  => $locale,
    ]));
});

it('keeps the plain product edit link when the grid request names no scope', function (): void {
    $product = app(ProductRepository::class)->create([
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => AttributeFamily::first()->id,
        'sku'                 => 'SCE-'.Str::random(8),
    ]);

    request()->replace([
        'managedColumns' => ['product_id', 'sku'],
        'productIds'     => [$product->id],
    ]);

    $grid = app(ProductDataGrid::class);

    $grid->prepare();

    $records = json_decode(json_encode($grid->formatData()['records']), true);

    $edit = collect(collect($records)->firstWhere('product_id', $product->id)['actions'] ?? [])->firstWhere('index', 'edit')['url'] ?? null;

    expect($edit)->toBe(route('admin.catalog.products.edit', $product->id));
});

it('tells the grid which channel or locale an attribute column reads', function (bool $perChannel, bool $perLocale, ?string $scope): void {
    $attribute = Attribute::factory()->create([
        'code'              => 'sc_'.Str::lower(Str::random(8)),
        'type'              => 'text',
        'value_per_channel' => $perChannel,
        'value_per_locale'  => $perLocale,
    ]);

    request()->replace(['managedColumns' => ['sku', $attribute->code]]);

    $grid = app(ProductDataGrid::class);

    $grid->prepare();

    $column = collect($grid->getColumns())->firstWhere('index', $attribute->code);

    expect($column)->not->toBeNull()
        ->and($column->scope)->toBe($scope);
})->with([
    'channel and locale' => [true, true, 'channel_locale'],
    'channel only'       => [true, false, 'channel'],
    'locale only'        => [false, true, 'locale'],
    'neither'            => [false, false, null],
]);

it('renders the scope hint slot in the grid column headers', function (): void {
    $response = get(route('admin.catalog.products.index'))->assertOk();

    expect($response->getContent())->toContain('data-grid-column-scope')
        ->and($response->getContent())->toContain('data-grid-scope');
});

it('shows channel specific values of the channel selected in the product grid when Elasticsearch is enabled', function (): void {
    $channel = Channel::factory()->create(['code' => 'grid_'.Str::lower(Str::random(6))]);

    [$product, $attribute] = productWithChannelSpecificName($channel, 'Kanal Name');

    config([
        'elasticsearch.enabled'                     => true,
        'elasticsearch.prefix'                      => 'testing',
        'elasticsearch.connection'                  => 'default',
        'elasticsearch.connections.default.hosts.0' => 'testhost:9200',
    ]);

    ElasticSearch::shouldReceive('makeConnection')
        ->andReturn(Mockery::mock('Webkul\ElasticSearch\Client\Fake\FakeElasticClient'));

    ElasticSearch::shouldReceive('search')
        ->andReturn([
            'hits' => [
                'total' => ['value' => 1],
                'hits'  => [['_id' => $product->id]],
            ],
        ]);

    $records = fn (string $channelCode): array => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->json('GET', route('admin.catalog.products.index'), [
            'pagination'     => ['page' => 1, 'per_page' => 10],
            'managedColumns' => ['sku', $attribute->code],
            'channel'        => $channelCode,
            'locale'         => $channel->locales->first()->code,
        ])
        ->assertOk()
        ->json('records');

    $selected = collect($records($channel->code))->firstWhere('product_id', $product->id);

    $default = collect($records(core()->getDefaultChannelCode()))->firstWhere('product_id', $product->id);

    expect($selected[$attribute->code] ?? null)->toBe('Kanal Name')
        ->and($default[$attribute->code] ?? null)->toBeEmpty()
        ->and(collect($selected['actions'])->firstWhere('index', 'edit')['url'])
        ->toContain('channel='.$channel->code);
});

it('turns the sticky header on only for the product grid', function (): void {
    expect(get(route('admin.catalog.products.index'))->assertOk()->getContent())
        ->toContain('sticky-header="true"');

    expect(get(route('admin.catalog.attributes.index'))->assertOk()->getContent())
        ->toContain('sticky-header="false"');
});

it('offers saving the drawer filters as a saved filter next to the dropdown form', function (): void {
    $content = get(route('admin.catalog.products.index'))->assertOk()->getContent();

    expect($content)->toContain('data-drawer-open-save-filter')
        ->and($content)->toContain('data-drawer-save-filter-form')
        ->and($content)->toContain('data-save-filter-form')
        ->and($content)->toContain('data-view-name');
});
