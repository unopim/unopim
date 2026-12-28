<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Models\Product;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;
use Webkul\Webhook\Models\Webhook;
use Webkul\Webhook\Services\WebhookService;

uses(InteractsWithTemplates::class);

beforeEach(function (): void {
    $this->variableAttribute('tpl_wh_name');
    $this->variableAttribute('tpl_wh_color');
    $this->templateAttribute('tpl_wh_title');
});

it('reports a changed template with its rendered old and new values', function (): void {
    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_wh_name'  => 'Lamp',
        'tpl_wh_title' => '{{ tpl_wh_name }} deal',
    ]]]);

    $product->values = ['common' => [
        'tpl_wh_name'  => 'Lamp',
        'tpl_wh_title' => '{{ tpl_wh_name | upper }} deal',
    ]];

    $product->save();

    $changes = app(WebhookService::class)->getProductChangesForWebhook($product);

    expect($changes['changed']['common']['tpl_wh_title'])->toBe(['old' => 'Lamp deal', 'new' => 'LAMP deal'])
        ->and(json_encode($changes))->not->toContain('{{')
        ->and($product->fresh()->values['common']['tpl_wh_title'])->toBe('{{ tpl_wh_name | upper }} deal');
});

it('reports a template whose output changed because a variable it reads changed', function (): void {
    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_wh_name'  => 'Lamp',
        'tpl_wh_title' => '{{ tpl_wh_name }} deal',
    ]]]);

    $product->values = ['common' => [
        'tpl_wh_name'  => 'Desk Lamp',
        'tpl_wh_title' => '{{ tpl_wh_name }} deal',
    ]];

    $product->save();

    $changes = app(WebhookService::class)->getProductChangesForWebhook($product);

    expect($changes['changed']['common']['tpl_wh_name'])->toBe(['old' => 'Lamp', 'new' => 'Desk Lamp'])
        ->and($changes['changed']['common']['tpl_wh_title'])->toBe(['old' => 'Lamp deal', 'new' => 'Desk Lamp deal']);
});

it('reports a changed template source even when its rendered output stays the same', function (): void {
    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_wh_name'  => 'lamp',
        'tpl_wh_title' => '{{ tpl_wh_name }} deal',
    ]]]);

    $product->values = ['common' => [
        'tpl_wh_name'  => 'lamp',
        'tpl_wh_title' => '{{ tpl_wh_name | lower }} deal',
    ]];

    $product->save();

    $changes = app(WebhookService::class)->getProductChangesForWebhook($product);

    expect($changes['changed']['common'])->toBe(['tpl_wh_title' => ['old' => 'lamp deal', 'new' => 'lamp deal']])
        ->and(json_encode($changes))->not->toContain('{{');
});

it('reports a common template source edit that only changes the output of another locale', function (): void {
    $this->variableAttribute('tpl_wh_local_name', 'text', ['value_per_locale' => 1]);

    $defaultLocale = core()->getDefaultLocaleCodeFromDefaultChannel();

    $localeValues = [
        $defaultLocale => ['tpl_wh_local_name' => 'LAMP'],
        'de_DE'        => ['tpl_wh_local_name' => 'lampe'],
    ];

    $product = Product::factory()->simple()->create(['values' => [
        'common'          => ['tpl_wh_title' => '{{ tpl_wh_local_name }} deal'],
        'locale_specific' => $localeValues,
    ]]);

    $product->values = [
        'common'          => ['tpl_wh_title' => '{{ tpl_wh_local_name | upper }} deal'],
        'locale_specific' => $localeValues,
    ];

    $product->save();

    $changes = app(WebhookService::class)->getProductChangesForWebhook($product);

    expect($changes['changed']['common']['tpl_wh_title'])->toBe(['old' => 'LAMP deal', 'new' => 'LAMP deal'])
        ->and(json_encode($changes))->not->toContain('{{');
});

it('reports a created product with its rendered templates', function (): void {
    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_wh_name'  => 'Lamp',
        'tpl_wh_title' => '{{ tpl_wh_name | upper }} deal',
    ]]]);

    $changes = app(WebhookService::class)->getProductChangesForWebhook($product);

    expect($changes['added']['common']['tpl_wh_title'])->toBe('LAMP deal');
});

it('renders inherited templates with the new variant values within the webhook byte budget', function (int $budget, string $expectedLocalizedTitle): void {
    $this->templateAttribute('tpl_wh_local_title', ['value_per_locale' => 1]);

    $parent = Product::factory()->configurable()->create(['values' => [
        'common'          => ['tpl_wh_title' => 'Color is {{ tpl_wh_color }}'],
        'locale_specific' => ['en_US' => ['tpl_wh_local_title' => '{{ tpl_wh_color | upper }}']],
    ]]);

    $variant = Product::factory()->simple()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['tpl_wh_color' => 'Graphite']],
    ]);

    app()->instance(ProductValuesRenderer::class, app(ProductValuesRenderer::class, ['maxBatchRenderedBytes' => $budget]));

    $changes = app(WebhookService::class)->getCreatedProductChangesForWebhook($variant);

    expect($changes['added']['common'])->toMatchArray([
        'tpl_wh_color' => 'Graphite',
        'tpl_wh_title' => 'Color is Graphite',
    ])->and($changes['added']['locale_specific']['en_US']['tpl_wh_local_title'])->toBe($expectedLocalizedTitle);
})->with([
    'both templates fit'            => [1000, 'GRAPHITE'],
    'the title exhausts the budget' => [17, '{{ tpl_wh_color | upper }}'],
]);

it('renders a template of the variant with the values it inherits', function (): void {
    $parent = Product::factory()->configurable()->create(['values' => ['common' => ['tpl_wh_name' => 'Lamp']]]);

    $variant = Product::factory()->simple()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['tpl_wh_title' => '{{ tpl_wh_name }} deal']],
    ]);

    $variant->values = ['common' => ['tpl_wh_title' => '{{ tpl_wh_name | upper }} deal']];

    $variant->save();

    $changes = app(WebhookService::class)->getProductChangesForWebhook($variant);

    expect($changes['changed']['common']['tpl_wh_title'])->toBe(['old' => 'Lamp deal', 'new' => 'LAMP deal'])
        ->and($changes['changed']['common'])->not->toHaveKey('tpl_wh_name')
        ->and($changes['added'])->toBe([]);
});

it('resolves the ancestors of a variant once for its old and new values', function (): void {
    $parent = Product::factory()->configurable()->create(['values' => ['common' => ['tpl_wh_name' => 'Lamp']]]);

    $variant = Product::factory()->simple()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['tpl_wh_title' => '{{ tpl_wh_name }} deal']],
    ]);

    $variant->values = ['common' => ['tpl_wh_title' => '{{ tpl_wh_name | upper }} deal']];

    $variant->save();

    DB::enableQueryLog();

    $changes = app(WebhookService::class)->getProductChangesForWebhook($variant);

    $ancestorLookups = collect(DB::getQueryLog())->filter(
        fn (array $entry): bool => str_contains($entry['query'], 'products') && str_contains(strtolower($entry['query']), ' in (')
    );

    DB::disableQueryLog();

    expect($changes['changed']['common']['tpl_wh_title'])->toBe(['old' => 'Lamp deal', 'new' => 'LAMP deal'])
        ->and($ancestorLookups)->toHaveCount(1);
});

it('does not report a template the variant only inherits', function (): void {
    $parent = Product::factory()->configurable()->create(['values' => ['common' => [
        'tpl_wh_title' => 'Color is {{ tpl_wh_color }}',
    ]]]);

    $variant = Product::factory()->simple()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['tpl_wh_color' => 'Graphite']],
    ]);

    $variant->values = ['common' => ['tpl_wh_color' => 'Silver']];

    $variant->save();

    $changes = app(WebhookService::class)->getProductChangesForWebhook($variant);

    expect($changes['changed']['common'])->toBe(['tpl_wh_color' => ['old' => 'Graphite', 'new' => 'Silver']]);
});

it('spends one rendered byte budget across the products of a webhook batch', function (): void {
    Http::fake(['*' => Http::response(['ok' => true], 200)]);

    app()->instance(ProductValuesRenderer::class, app(ProductValuesRenderer::class, ['maxBatchRenderedBytes' => 9]));

    $ids = collect(['WH-BUDGET-1', 'WH-BUDGET-2'])
        ->map(fn (string $sku): int => Product::factory()->simple()->create(['sku' => $sku, 'values' => ['common' => [
            'tpl_wh_name'  => 'Lamp',
            'tpl_wh_title' => '{{ tpl_wh_name }} deal',
        ]]])->id)
        ->all();

    Webhook::create([
        'name'      => 'Hook',
        'url'       => 'https://8.8.8.8/hook',
        'is_active' => true,
        'events'    => [WebhookService::EVENT_PRODUCT_UPDATED],
    ]);

    app(WebhookService::class)->sendBatchByIds($ids);

    Http::assertSent(fn (Request $request): bool => collect($request->data()['data'] ?? [])
        ->pluck('changes.added.common.tpl_wh_title')
        ->all() === ['Lamp deal', '{{ tpl_wh_name }} deal']);
});
