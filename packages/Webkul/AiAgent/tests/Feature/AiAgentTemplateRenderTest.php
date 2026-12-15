<?php

use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Laravel\Ai\Tools\Request;
use Webkul\Admin\Tests\Support\InMemoryEmbeddingElasticSearch;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Tools\ExportProducts;
use Webkul\AiAgent\Chat\Tools\GetProductDetails;
use Webkul\AiAgent\Jobs\IndexProductEmbeddingsJob;
use Webkul\AiAgent\Services\VectorStore\ProductEmbeddingDocumentBuilder;
use Webkul\AiAgent\Services\VectorStore\ProductEmbeddingIndex;
use Webkul\Attribute\Models\Attribute;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Models\Product;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

uses(InteractsWithTemplates::class);

function templateRenderChatContext(string $locale = 'en_US', string $channel = 'default', ?Admin $user = null): ChatContext
{
    return new ChatContext(
        message: 'Show the product',
        history: [],
        productId: null,
        productSku: null,
        productName: null,
        locale: $locale,
        channel: $channel,
        platform: new MagicAIPlatform(['provider' => 'openai', 'models' => 'gpt-4o']),
        model: 'gpt-4o',
        user: $user ?? Admin::factory()->create([
            'role_id' => Role::factory()->create(['permission_type' => 'all'])->id,
        ]),
    );
}

function templateRenderProductDetails(Product $product, ?ChatContext $context = null): array
{
    $tool = resolve(GetProductDetails::class)->register($context ?? templateRenderChatContext());

    return json_decode((string) $tool->handle(new Request(['sku' => $product->sku])), true);
}

beforeEach(function (): void {
    $this->variableAttribute('tpl_ai_name');
    $this->templateAttribute('tpl_ai_title');
});

it('returns rendered values and the template sources from the product details tool', function (): void {
    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_ai_name'  => 'Lamp',
        'tpl_ai_title' => '{{ tpl_ai_name }} deal',
    ]]]);

    $details = templateRenderProductDetails($product);

    expect($details['values']['common']['tpl_ai_title'])->toBe('Lamp deal')
        ->and($details['values']['common']['tpl_ai_name'])->toBe('Lamp')
        ->and($details['template_sources'])->toBe(['common.tpl_ai_title' => '{{ tpl_ai_name }} deal'])
        ->and($product->fresh()->values['common']['tpl_ai_title'])->toBe('{{ tpl_ai_name }} deal');
});

it('renders a variant template with inherited values and returns only the keys the variant owns', function (): void {
    $parent = Product::factory()->configurable()->create([
        'values' => ['common' => ['tpl_ai_name' => 'Lamp']],
    ]);

    $variant = Product::factory()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['sku' => $parent->sku.'-red', 'tpl_ai_title' => '{{ tpl_ai_name }} deal']],
    ]);

    $details = templateRenderProductDetails($variant);

    expect($details['values']['common']['tpl_ai_title'])->toBe('Lamp deal')
        ->and($details['values']['common'])->not->toHaveKey('tpl_ai_name');
});

it('renders the product details in the channel and locale of the chat', function (): void {
    $this->variableAttribute('tpl_ai_local_name', 'text', ['value_per_locale' => 1]);
    $this->variableAttribute('tpl_ai_tagline', 'text', ['value_per_channel' => 1]);
    $this->templateAttribute('tpl_ai_headline', ['value_per_locale' => 1]);

    $channel = $this->templateChannel(['EUR'], ['en_US', 'de_DE']);

    $product = Product::factory()->simple()->create(['values' => [
        'common'          => ['tpl_ai_title' => '{{ tpl_ai_local_name }} deal'],
        'locale_specific' => [
            'en_US' => ['tpl_ai_local_name' => 'Lamp', 'tpl_ai_headline' => '{{ tpl_ai_tagline }}'],
            'de_DE' => ['tpl_ai_local_name' => 'Lampe'],
        ],
        'channel_specific' => [
            core()->getDefaultChannelCode() => ['tpl_ai_tagline' => 'Store'],
            $channel->code                  => ['tpl_ai_tagline' => 'Online'],
        ],
    ]]);

    $details = templateRenderProductDetails($product, templateRenderChatContext('de_DE', $channel->code));

    expect($details['values']['common']['tpl_ai_title'])->toBe('Lampe deal')
        ->and($details['values']['locale_specific']['en_US']['tpl_ai_headline'])->toBe('Online');
});

it('lists only the values of attributes that can hold a template as template sources', function (): void {
    $this->variableAttribute('tpl_ai_plain');

    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_ai_name'  => 'Lamp',
        'tpl_ai_plain' => 'Use {{ tpl_ai_name }} as is',
        'tpl_ai_title' => '{{ tpl_ai_name }} deal',
    ]]]);

    $details = templateRenderProductDetails($product);

    expect($details['values']['common']['tpl_ai_plain'])->toBe('Use {{ tpl_ai_name }} as is')
        ->and($details['template_sources'])->toBe(['common.tpl_ai_title' => '{{ tpl_ai_name }} deal']);
});

it('leaves the product details without template sources when no value holds a template', function (): void {
    $product = Product::factory()->simple()->create(['values' => ['common' => ['tpl_ai_name' => 'Lamp']]]);

    expect(templateRenderProductDetails($product))->not->toHaveKey('template_sources');
});

it('denies permissions to an admin without a role', function (): void {
    $admin = Admin::factory()->create(['role_id' => null]);

    expect(templateRenderChatContext(user: $admin)->hasPermission('catalog.products'))->toBeFalse();
});

it('writes the rendered description into the chat export rows', function (): void {
    Attribute::query()->where('code', 'description')->update(['enable_templates' => 1, 'validation' => null]);

    $product = Product::factory()->simple()->create(['values' => [
        'common'                  => ['tpl_ai_name' => 'Lamp'],
        'channel_locale_specific' => ['default' => ['en_US' => ['description' => '<p>{{ tpl_ai_name }} for every desk</p>']]],
    ]]);

    $exportProducts = resolve(ExportProducts::class);

    $rows = $exportProducts->buildCsvRows(
        $exportProducts->collectProducts(['skus' => [$product->sku], 'status' => 'all']),
        templateRenderChatContext(),
    );

    expect($rows[1][0])->toBe($product->sku)
        ->and($rows[1][4])->toBe('<p>Lamp for every desk</p>');
});

it('renders the chat export rows in the channel and locale of the chat', function (): void {
    $channel = $this->templateChannel(['EUR'], ['en_US', 'de_DE']);

    $product = Product::factory()->simple()->create(['values' => ['common' => ['tpl_ai_title' => '{{ tpl_ai_name }} deal']]]);

    $exportProducts = resolve(ExportProducts::class);

    $products = $exportProducts->collectProducts(['skus' => [$product->sku], 'status' => 'all']);

    $renderer = Mockery::mock(ProductValuesRenderer::class);

    $renderer->shouldReceive('renderOwnRows')
        ->once()
        ->with($products, $channel->code, 'de_DE')
        ->andReturn([$product->id => ['channel_locale_specific' => [$channel->code => ['de_DE' => ['name' => 'Lampe']]]]]);

    app()->instance(ProductValuesRenderer::class, $renderer);

    $rows = $exportProducts->buildCsvRows($products, templateRenderChatContext('de_DE', $channel->code));

    expect($rows[1][0])->toBe($product->sku)
        ->and($rows[1][1])->toBe('Lampe');
});

it('embeds the rendered template output instead of the source', function (): void {
    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_ai_name'  => 'Lamp',
        'tpl_ai_title' => '{{ tpl_ai_name }} deal',
    ]]]);

    config(['ai-agent.vector_store.enabled' => true, 'elasticsearch.enabled' => true]);

    (new InMemoryEmbeddingElasticSearch)->install();

    Embeddings::fake([[array_fill(0, 8, 0.5)]]);

    (new IndexProductEmbeddingsJob([$product->id]))->handle(new ProductEmbeddingIndex, new ProductEmbeddingDocumentBuilder);

    Embeddings::assertGenerated(fn (EmbeddingsPrompt $prompt): bool => $prompt->contains('tpl_ai_title: Lamp deal') && ! $prompt->contains('{{'));
});
