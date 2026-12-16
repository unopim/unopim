<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Jobs\RenderStaleProductsJob;
use Webkul\Product\Models\Product;
use Webkul\Product\Templates\RenderedValueIndexer;
use Webkul\Product\Templates\TemplateParser;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;

uses(InteractsWithTemplates::class);

beforeEach(function (): void {
    config(['elasticsearch.enabled' => false, 'products.rendered_values_inline_limit' => 50]);

    $this->channel = $this->templateChannel(['EUR'], ['en_US']);

    $this->variableAttribute('rs_color');
    $this->templateAttribute('rs_title');

    $this->localeId = DB::table('locales')->where('code', 'en_US')->value('id');

    $this->renderedTitle = fn (int $productId): ?string => data_get(json_decode((string) DB::table('product_rendered_values')
        ->where('product_id', $productId)
        ->where('channel_id', $this->channel->id)
        ->where('locale_id', $this->localeId)
        ->value('values'), true), 'common.rs_title');

    $this->staleSince = fn (int $productId): array => DB::table('product_rendered_values')
        ->where('product_id', $productId)
        ->pluck('stale_since')
        ->all();

    $this->templated = fn (string $color, string $template = '{{ rs_color }} edition'): array => [
        'common' => ['rs_title' => $template, 'rs_color' => $color],
    ];
});

it('renders the template values of a product when it is created and when its values change', function (): void {
    $product = Product::factory()->create(['values' => ($this->templated)('Red')]);

    expect(($this->renderedTitle)($product->id))->toBe('Red edition');

    $product->values = ($this->templated)('Blue');

    $product->save();

    expect(($this->renderedTitle)($product->id))->toBe('Blue edition');
});

it('renders the variants again when the parent template changes', function (): void {
    $parent = Product::factory()->configurable()->create(['values' => ($this->templated)('Red')]);

    $variant = Product::factory()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['sku' => $parent->sku.'-blue', 'rs_color' => 'Blue']],
    ]);

    expect(($this->renderedTitle)($variant->id))->toBe('Blue edition');

    $parent->values = ($this->templated)('Red', '{{ rs_color }} special');

    $parent->save();

    expect(($this->renderedTitle)($variant->id))->toBe('Blue special');
});

it('renders the product once the transaction that saves it commits', function (): void {
    DB::transaction(function (): void {
        $product = Product::factory()->create(['values' => ($this->templated)('Red')]);

        $this->productId = $product->id;

        expect(($this->renderedTitle)($product->id))->toBeNull();
    });

    expect(($this->renderedTitle)($this->productId))->toBe('Red edition');
});

it('leaves the stored values alone when a save changes neither the values nor the parent', function (): void {
    $product = Product::factory()->create(['values' => ($this->templated)('Red')]);

    DB::table('product_rendered_values')->where('product_id', $product->id)->update([
        'values' => json_encode(['common' => ['rs_title' => 'Untouched']]),
    ]);

    $product->status = ! $product->status;

    $product->save();

    expect(($this->renderedTitle)($product->id))->toBe('Untouched');
});

it('leaves the stored values alone when a save only reorders the value keys', function (): void {
    $product = Product::factory()->create(['values' => ($this->templated)('Red')]);

    DB::table('product_rendered_values')->where('product_id', $product->id)->update([
        'values' => json_encode(['common' => ['rs_title' => 'Untouched']]),
    ]);

    $product->values = ['common' => array_reverse($product->values['common'], true)];

    $product->save();

    expect(($this->renderedTitle)($product->id))->toBe('Untouched');
});

it('keeps the stored values current while Elasticsearch is on', function (): void {
    $productId = Product::factory()->create(['values' => ['common' => ['rs_color' => 'Red']]])->id;

    DB::table('products')->where('id', $productId)->update(['values' => json_encode(($this->templated)('Red'))]);

    config(['elasticsearch.enabled' => true]);

    app(RenderedValueIndexer::class)->sync([$productId]);

    config(['elasticsearch.enabled' => false]);

    expect(($this->renderedTitle)($productId))->toBe('Red edition');
});

it('marks the rows stale and queues the job when more products than the inline limit change', function (): void {
    Queue::fake();

    $rendered = Product::factory()->create(['values' => ($this->templated)('Red')]);

    $unrendered = Product::factory()->create(['values' => ['common' => ['rs_color' => 'Blue']]]);

    DB::table('products')->where('id', $unrendered->id)->update(['values' => json_encode(($this->templated)('Blue'))]);

    config(['products.rendered_values_inline_limit' => 1]);

    app(RenderedValueIndexer::class)->sync([$rendered->id, $unrendered->id]);

    expect(($this->staleSince)($rendered->id))->each->not->toBeNull()
        ->and(($this->renderedTitle)($rendered->id))->toBe('Red edition')
        ->and(DB::table('product_rendered_values')->where('product_id', $unrendered->id)->pluck('values')->all())->toBe(['{}'])
        ->and(($this->staleSince)($unrendered->id))->each->not->toBeNull();

    Queue::assertPushedOn('system', RenderStaleProductsJob::class);
});

it('renders stale products through the job while Elasticsearch is on', function (): void {
    $product = Product::factory()->create(['values' => ($this->templated)('Red')]);

    DB::table('products')->where('id', $product->id)->update(['values' => json_encode(($this->templated)('Green'))]);

    app(RenderedValueIndexer::class)->markStale([$product->id]);

    config(['elasticsearch.enabled' => true]);

    app()->call([new RenderStaleProductsJob, 'handle']);

    expect(($this->renderedTitle)($product->id))->toBe('Green edition')
        ->and(($this->staleSince)($product->id))->each->toBeNull();
});

it('renders the products an import batch saved with their variants', function (): void {
    $parent = Product::factory()->configurable()->create(['values' => ($this->templated)('Red')]);

    $variant = Product::factory()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['sku' => $parent->sku.'-blue', 'rs_color' => 'Blue']],
    ]);

    DB::table('products')->where('id', $parent->id)->update(['values' => json_encode(($this->templated)('Red', '{{ rs_color }} imported'))]);

    config(['products.rendered_values_inline_limit' => 0]);

    Event::dispatch('data_transfer.imports.batch.product.save.after', [
        'product_id'  => [$parent->id],
        'created_ids' => [],
        'updated_ids' => [$parent->id],
    ]);

    expect(($this->renderedTitle)($parent->id))->toBe('Red imported')
        ->and(($this->renderedTitle)($variant->id))->toBe('Blue imported');
});

it('renders a product again when its values change while it renders', function (): void {
    $product = Product::factory()->create(['values' => ($this->templated)('Red')]);

    $indexer = new class(app(ProductValuesRenderer::class), app(VariantValueResolver::class), app(TemplateParser::class), app(AttributeService::class)) extends RenderedValueIndexer
    {
        public ?Closure $beforeFirstRender = null;

        protected function resolvedValues(array $productIds): array
        {
            $values = parent::resolvedValues($productIds);

            if ($this->beforeFirstRender !== null) {
                ($this->beforeFirstRender)();

                $this->beforeFirstRender = null;
            }

            return $values;
        }
    };

    $indexer->beforeFirstRender = fn () => DB::table('products')->where('id', $product->id)->update(['values' => json_encode(($this->templated)('Blue'))]);

    $indexer->refresh([$product->id]);

    expect(($this->renderedTitle)($product->id))->toBe('Blue edition');
});
