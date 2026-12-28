<?php

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Core\Facades\ElasticSearch;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackBatch;
use Webkul\ElasticSearch\Observers\Product as ProductIndexObserver;
use Webkul\Product\Contracts\ProductValuesRenderer as ProductValuesRendererContract;
use Webkul\Product\Contracts\TemplateRenderer;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Templates\ProductValuesRenderer;
use Webkul\Product\Templates\TemplateParser;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;

uses(InteractsWithTemplates::class);

beforeEach(function (): void {
    config([
        'elasticsearch.enabled'                     => true,
        'elasticsearch.prefix'                      => 'testing',
        'elasticsearch.connection'                  => 'default',
        'elasticsearch.connections.default.hosts.0' => 'testhost:9200',
    ]);

    ElasticSearch::shouldReceive('makeConnection')
        ->andReturn(Mockery::mock('Webkul\ElasticSearch\Client\Fake\FakeElasticClient'))
        ->zeroOrMoreTimes();

    $this->variableAttribute('tpl_es_brand');
    $this->variableAttribute('tpl_es_name', 'text', ['value_per_locale' => 1]);
    $this->templateAttribute('tpl_es_title');
    $this->templateAttribute('tpl_es_headline', ['value_per_locale' => 1]);
});

function fakeProductIndices(): void
{
    $indicesMock = Mockery::mock('Elastic\Elasticsearch\Endpoints\Indices');

    $existsResponse = Mockery::mock('Elastic\Elasticsearch\Response\Elasticsearch');

    $existsResponse->shouldReceive('asBool')->andReturn(true);

    $indicesMock->shouldReceive('exists')->andReturn($existsResponse);
    $indicesMock->shouldReceive('putSettings')->andReturn([]);
    $indicesMock->shouldReceive('delete')->andReturn([]);
    $indicesMock->shouldReceive('create')->andReturn([]);

    ElasticSearch::shouldReceive('indices')->andReturn($indicesMock);
}

function templateIndexFamily(): array
{
    config(['elasticsearch.enabled' => false]);

    $parent = Product::factory()->configurable()->create(['sku' => 'TPL-ES-PARENT', 'values' => ['common' => [
        'sku'          => 'TPL-ES-PARENT',
        'tpl_es_brand' => 'Acme',
        'tpl_es_title' => '{{ tpl_es_brand | upper }} {{ sku }}',
    ]]]);

    $variant = Product::factory()->simple()->create([
        'sku'       => 'TPL-ES-RED',
        'parent_id' => $parent->id,
        'values'    => ['common' => ['sku' => 'TPL-ES-RED']],
    ]);

    config(['elasticsearch.enabled' => true]);

    return [$parent, $variant];
}

it('indexes the rendered templates of every scope when a product is saved', function (): void {
    $indexed = null;

    ElasticSearch::shouldReceive('index')
        ->once()
        ->withArgs(function (array $args) use (&$indexed): bool {
            $indexed = $args['body']['values'];

            return true;
        });

    $product = Product::factory()->simple()->create(['sku' => 'TPL-ES-SIMPLE', 'values' => [
        'common' => [
            'sku'          => 'TPL-ES-SIMPLE',
            'tpl_es_brand' => 'Acme',
            'tpl_es_title' => '{{ tpl_es_brand | upper }} {{ sku }}',
        ],
        'locale_specific' => [
            'de_DE' => ['tpl_es_name' => 'Sonnenbrille', 'tpl_es_headline' => '{{ tpl_es_name | upper }}'],
        ],
    ]]);

    expect($indexed['common']['tpl_es_title-textarea'])->toBe('ACME TPL-ES-SIMPLE')
        ->and($indexed['locale_specific']['de_DE']['tpl_es_headline-textarea'])->toBe('SONNENBRILLE')
        ->and($product->fresh()->values['common']['tpl_es_title'])->toBe('{{ tpl_es_brand | upper }} {{ sku }}');
});

it('loads no channel or locale when it indexes a saved product that holds no template', function (): void {
    config(['elasticsearch.enabled' => false]);

    $product = Product::factory()->simple()->create(['sku' => 'TPL-ES-PLAIN', 'values' => ['common' => [
        'sku'          => 'TPL-ES-PLAIN',
        'tpl_es_brand' => 'Acme',
    ]]]);

    config(['elasticsearch.enabled' => true]);

    ElasticSearch::shouldReceive('index')->once();

    DB::flushQueryLog();
    DB::enableQueryLog();

    app(ProductIndexObserver::class)->updated($product);

    $channelQueries = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'channel'));

    DB::disableQueryLog();

    expect($channelQueries)->toBe([]);
});

it('indexes a template inherited from the parent with the values of the variant when the variant is saved', function (): void {
    [, $variant] = templateIndexFamily();

    $indexed = null;

    ElasticSearch::shouldReceive('index')
        ->once()
        ->withArgs(function (array $args) use (&$indexed): bool {
            $indexed = $args['body']['values'];

            return true;
        });

    $variant->status = 0;

    $variant->save();

    expect($indexed['common']['tpl_es_title-textarea'])->toBe('ACME TPL-ES-RED')
        ->and($variant->fresh()->values['common'])->not->toHaveKey('tpl_es_title');
});

it('indexes a product saved in a later job with the attribute definitions of that job', function (): void {
    $indexedTitles = [];

    ElasticSearch::shouldReceive('index')
        ->twice()
        ->andReturnUsing(function (array $args) use (&$indexedTitles): array {
            $indexedTitles[] = $args['body']['values']['common']['tpl_es_title-textarea'];

            return [];
        });

    $product = Product::factory()->simple()->create(['sku' => 'TPL-ES-JOB', 'values' => ['common' => [
        'sku'          => 'TPL-ES-JOB',
        'tpl_es_brand' => 'Acme',
        'tpl_es_title' => '{{ tpl_es_brand | upper }} {{ sku }}',
    ]]]);

    Attribute::query()->where('code', 'tpl_es_title')->update(['enable_templates' => 0]);

    app()->forgetScopedInstances();

    $product->status = 0;

    $product->save();

    expect($indexedTitles)->toBe(['ACME TPL-ES-JOB', '{{ tpl_es_brand | upper }} {{ sku }}']);
});

it('indexes rendered and inherited templates when the whole catalog is reindexed', function (): void {
    [$parent, $variant] = templateIndexFamily();

    fakeProductIndices();

    $documents = [];

    ElasticSearch::shouldReceive('bulk')->andReturnUsing(function (array $args) use (&$documents): array {
        foreach (array_chunk($args['body'], 2) as [$action, $document]) {
            $documents[$action['index']['_id']] = $document;
        }

        return ['errors' => false, 'items' => []];
    });

    Artisan::call('unopim:product:index', ['--fresh' => true]);

    expect($documents[$parent->id]['values']['common']['tpl_es_title-textarea'])->toBe('ACME TPL-ES-PARENT')
        ->and($documents[$variant->id]['values']['common']['tpl_es_title-textarea'])->toBe('ACME TPL-ES-RED');
});

it('sends each chunk of a reindex to Elasticsearch before it renders the next chunk', function (): void {
    [$parent] = templateIndexFamily();

    $skus = array_map(fn (int $number): string => "TPL-ES-BULK-{$number}", range(1, 501));

    DB::table('products')->insert(array_map(fn (string $sku): array => [
        'sku'                 => $sku,
        'type'                => ProductType::Simple->value,
        'parent_id'           => null,
        'attribute_family_id' => $parent->attribute_family_id,
        'values'              => json_encode(['common' => ['sku' => $sku, 'tpl_es_brand' => 'Acme', 'tpl_es_title' => '{{ tpl_es_brand | upper }}']]),
        'status'              => 1,
        'created_at'          => now(),
        'updated_at'          => now(),
    ], $skus));

    $recorder = new class(app(TemplateRenderer::class), app(TemplateParser::class), app(AttributeService::class), app(VariantValueResolver::class)) extends ProductValuesRenderer
    {
        public array $events = [];

        public function renderRows(iterable $rows, ?string $channel = null, ?string $locale = null, ?int &$remainingBytes = null): array
        {
            $this->events[] = 'render';

            return parent::renderRows($rows, $channel, $locale, $remainingBytes);
        }
    };

    $this->app->instance(ProductValuesRendererContract::class, $recorder);

    fakeProductIndices();

    $documents = [];

    ElasticSearch::shouldReceive('bulk')->andReturnUsing(function (array $args) use ($recorder, &$documents): array {
        $recorder->events[] = 'bulk';

        foreach (array_chunk($args['body'], 2) as [$action, $document]) {
            $documents[$action['index']['_id']] = $document;
        }

        return ['errors' => false, 'items' => []];
    });

    Artisan::call('unopim:product:index', ['--fresh' => true]);

    $chunks = intdiv(count($recorder->events), 2);

    $titles = DB::table('products')->whereIn('sku', $skus)->pluck('id')
        ->map(fn (int $id): ?string => $documents[$id]['values']['common']['tpl_es_title-textarea'] ?? null)
        ->unique()
        ->values()
        ->all();

    expect($chunks)->toBeGreaterThan(1)
        ->and($recorder->events)->toBe(array_merge(...array_fill(0, $chunks, ['render', 'bulk'])))
        ->and($titles)->toBe(['ACME']);
});

it('indexes rendered and inherited templates for an import batch', function (): void {
    [$parent, $variant] = templateIndexFamily();

    $batch = JobTrackBatch::factory()->create([
        'job_track_id' => JobTrack::factory()->create()->id,
        'data'         => [['sku' => $parent->sku], ['sku' => $variant->sku]],
    ]);

    $documents = [];

    ElasticSearch::shouldReceive('bulk')
        ->once()
        ->withArgs(function (array $args) use (&$documents): bool {
            foreach (array_chunk($args['body'], 2) as [$action, $document]) {
                $documents[$action['index']['_id']] = $document;
            }

            return true;
        })
        ->andReturn(['errors' => false, 'items' => []]);

    app(Importer::class)->indexBatch($batch);

    expect($documents[$parent->id]['values']['common']['tpl_es_title-textarea'])->toBe('ACME TPL-ES-PARENT')
        ->and($documents[$variant->id]['values']['common']['tpl_es_title-textarea'])->toBe('ACME TPL-ES-RED');
});
