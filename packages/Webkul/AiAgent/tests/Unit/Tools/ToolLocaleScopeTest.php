<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Tools\BulkEdit;
use Webkul\AiAgent\Chat\Tools\CreateProduct;
use Webkul\AiAgent\Chat\Tools\GenerateContent;
use Webkul\AiAgent\DTOs\ImageProductContext;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Services\EnrichmentService;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\Product\Models\Product;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

beforeEach(function (): void {
    Queue::fake();

    Locale::whereIn('code', ['en_US', 'de_DE'])->update(['status' => 1]);

    DB::table('channel_locales')
        ->where('locale_id', Locale::where('code', 'de_DE')->value('id'))
        ->delete();
});

function makeToolLocaleScopeChannel(string $localeCode): Channel
{
    $channel = Channel::factory()->create();

    $channel->locales()->sync([Locale::where('code', $localeCode)->value('id')]);

    return $channel;
}

function runToolLocaleScopeBulkEdit(ChatContext $context, array $arguments): array
{
    return json_decode(
        app(BulkEdit::class)->register($context)->handle(new Request($arguments)),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
}

function runToolLocaleScopeCreateProduct(ChatContext $context, array $arguments): array
{
    return json_decode(
        app(CreateProduct::class)->register($context)->handle(new Request($arguments)),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
}

it('rejects bulk_edit when the chosen channel does not support the chosen locale', function (): void {
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');

    $product = Product::factory()->simple()->create(['status' => 1]);
    $before = $product->fresh()->values;

    $result = runToolLocaleScopeBulkEdit(
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.edit', 'catalog.products.bulk_edit'],
            'de_DE',
            false,
            $englishOnlyChannel->code,
        ),
        [
            'filter_by'    => 'status',
            'filter_value' => 'active',
            'changes_json' => json_encode(['name' => 'Deutscher Name']),
            'limit'        => 1,
        ],
    );

    expect($result['error'] ?? '')
        ->toContain('de_DE')
        ->toContain($englishOnlyChannel->code)
        ->toContain('not enabled')
        ->and($result)->not->toHaveKey('result')
        ->and($product->fresh()->values)->toEqual($before);
});

it('writes create_product channel-locale values only to channels that support the locale', function (): void {
    $germanChannel = makeToolLocaleScopeChannel('de_DE');
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');

    $sku = 'LOCALE-SCOPE-'.random_int(10000, 99999);

    $result = runToolLocaleScopeCreateProduct(
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.create'],
            'de_DE',
            false,
            $englishOnlyChannel->code,
        ),
        [
            'sku'    => $sku,
            'name'   => 'Deutsches Produkt',
            'family' => 'default',
        ],
    );

    $values = Product::where('sku', $sku)->firstOrFail()->values;

    expect($result['result']['created'] ?? null)->toBeTrue()
        ->and(data_get($values, "channel_locale_specific.{$germanChannel->code}.de_DE.name"))->toBe('Deutsches Produkt')
        ->and(isset($values['channel_locale_specific'][$englishOnlyChannel->code]))->toBeFalse();
});

it('rejects create_product when no channel supports the conversation locale', function (): void {
    makeToolLocaleScopeChannel('en_US');

    $sku = 'LOCALE-SCOPE-'.random_int(10000, 99999);

    $result = runToolLocaleScopeCreateProduct(
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.create'],
            'de_DE',
        ),
        [
            'sku'    => $sku,
            'name'   => 'Deutsches Produkt',
            'family' => 'default',
        ],
    );

    expect($result['error'] ?? '')->toContain('de_DE')->toContain('not enabled on any channel')
        ->and(Product::where('sku', $sku)->exists())->toBeFalse();
});

it('rejects generate_content when the chosen channel does not support the chosen locale', function (): void {
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $product = Product::factory()->simple()->create();
    $before = $product->fresh()->values;

    $this->mock(EnrichmentService::class, function ($mock): void {
        $mock->shouldReceive('productContext')->andReturn([
            new ImageProductContext,
            ['locale' => 'de_DE', 'instruction' => '', 'common' => []],
        ]);
        $mock->shouldReceive('enrich')->andReturn(
            (new ImageProductContext)->withEnrichment(['name' => 'Deutscher Name'])
        );
    });

    $this->mock(AiApiClient::class, function ($mock): void {
        $mock->shouldReceive('configure')->andReturnSelf();
    });

    $role = Role::factory()->create([
        'permission_type' => 'custom',
        'permissions'     => ['catalog', 'catalog.products', 'catalog.products.edit'],
    ]);

    $platform = MagicAIPlatform::create([
        'label'      => 'OpenAI',
        'provider'   => 'openai',
        'api_key'    => 'test-key',
        'models'     => 'gpt-4o-mini',
        'status'     => true,
        'is_default' => true,
    ]);

    $context = new ChatContext(
        message: 'Run the tool',
        history: [],
        productId: null,
        productSku: null,
        productName: null,
        locale: 'de_DE',
        channel: $englishOnlyChannel->code,
        platform: $platform,
        model: 'gpt-4o',
        user: Admin::factory()->create(['role_id' => $role->id]),
    );

    $result = json_decode(
        app(GenerateContent::class)
            ->register($context)
            ->handle(new Request(['sku' => $product->sku])),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    expect($result['error'] ?? '')
        ->toContain('de_DE')
        ->toContain($englishOnlyChannel->code)
        ->toContain('not enabled')
        ->and($product->fresh()->values)->toEqual($before);
});
