<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Product\Models\Product;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;

uses(InteractsWithTemplates::class);

beforeEach(function (): void {
    config(['elasticsearch.enabled' => false, 'products.rendered_values_inline_limit' => 50]);

    $this->loginAsAdmin();

    $this->channel = $this->templateChannel(['EUR'], ['en_US', 'de_DE']);

    $suffix = Str::lower(Str::random(6));

    $this->brand = 'grv_brand_'.$suffix;
    $this->title = 'grv_title_'.$suffix;
    $this->headline = 'grv_headline_'.$suffix;

    $this->variableAttribute($this->brand, 'text', ['value_per_locale' => 1]);
    $this->templateAttribute($this->title, ['is_filterable' => 1]);
    $this->variableAttribute($this->headline, 'text', ['enable_templates' => 1]);

    $this->templated = fn (array $brands, ?string $template = null): array => [
        'common'          => [$this->title => $template ?? '{{ '.$this->brand.' }} edition', $this->headline => '{{ '.$this->brand.' }}quickmark'],
        'locale_specific' => collect($brands)->map(fn (string $brand): array => [$this->brand => $brand])->all(),
    ];

    $this->gridSkus = function (array $parameters, string $locale = 'en_US'): array {
        app()->forgetInstance(AttributeService::class);

        return collect(
            $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
                ->json('GET', route('admin.catalog.products.index'), [
                    ...$parameters,
                    'channel'    => $this->channel->code,
                    'locale'     => $locale,
                    'pagination' => ['page' => 1, 'per_page' => 50],
                ])->assertOk()->json('records')
        )->pluck('sku')->all();
    };

    $this->titleHas = fn (string $value, string $locale = 'en_US'): array => ($this->gridSkus)([
        'filters' => [$this->title => [['operator' => 'has', 'value' => $value]]],
    ], $locale);
});

it('filters products by the rendered value of a template attribute', function (): void {
    $product = Product::factory()->create(['values' => ($this->templated)(['en_US' => 'Verano'])]);

    expect(($this->titleHas)('verano edition'))->toContain($product->sku)
        ->and(($this->titleHas)($this->brand))->not->toContain($product->sku);
});

it('matches a variant by the value its parent template renders for it', function (): void {
    $parent = Product::factory()->configurable()->create(['values' => ($this->templated)(['en_US' => 'Verano'])]);

    $variant = Product::factory()->create([
        'parent_id' => $parent->id,
        'values'    => [
            'common'          => ['sku' => $parent->sku.'-halden'],
            'locale_specific' => ['en_US' => [$this->brand => 'Halden']],
        ],
    ]);

    expect(($this->titleHas)('halden edition'))->toContain($variant->sku)->not->toContain($parent->sku)
        ->and(($this->titleHas)('verano edition'))->toContain($parent->sku)->not->toContain($variant->sku);
});

it('reads the value rendered for the requested locale', function (): void {
    $product = Product::factory()->create(['values' => ($this->templated)(['en_US' => 'Verano', 'de_DE' => 'Sommer'])]);

    expect(($this->titleHas)('sommer edition', 'de_DE'))->toContain($product->sku)
        ->and(($this->titleHas)('verano edition', 'de_DE'))->not->toContain($product->sku);
});

it('falls back to the stored value when a product has no rendered row', function (): void {
    $product = Product::factory()->create(['values' => ($this->templated)(['en_US' => 'Verano'])]);

    DB::table('product_rendered_values')->where('product_id', $product->id)->delete();

    expect(($this->titleHas)('verano edition'))->not->toContain($product->sku)
        ->and(($this->titleHas)($this->brand))->toContain($product->sku);
});

it('sorts products by their rendered value and then by id', function (): void {
    $rendered = Product::factory()->create(['values' => ($this->templated)(['en_US' => 'Aaa'])]);
    $first = Product::factory()->create(['values' => ($this->templated)(['en_US' => 'Mmm'], 'Mmm edition')]);
    $second = Product::factory()->create(['values' => ($this->templated)(['en_US' => 'Mmm'], 'Mmm edition')]);

    $sortedSkus = fn (string $order): array => ($this->gridSkus)([
        'filters' => ['indices' => [$rendered->id, $first->id, $second->id]],
        'sort'    => ['column' => $this->title, 'order' => $order],
    ]);

    expect($sortedSkus('asc'))->toBe([$rendered->sku, $first->sku, $second->sku])
        ->and($sortedSkus('desc'))->toBe([$second->sku, $first->sku, $rendered->sku]);
});

it('finds a product in the quick search by its rendered template value', function (): void {
    config(['products.search_fields' => ['sku', $this->headline]]);

    $product = Product::factory()->create(['values' => ($this->templated)(['en_US' => 'Verano'])]);

    expect(($this->gridSkus)(['filters' => ['all' => ['veranoquickmark']]]))->toContain($product->sku)
        ->and(($this->gridSkus)(['filters' => ['all' => [$this->brand]]]))->not->toContain($product->sku);
});
