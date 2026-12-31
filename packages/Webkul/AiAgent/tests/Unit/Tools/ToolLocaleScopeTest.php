<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Image;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Contracts\PimTool;
use Webkul\AiAgent\Chat\Tools\BulkEdit;
use Webkul\AiAgent\Chat\Tools\CreateProduct;
use Webkul\AiAgent\Chat\Tools\EditImage;
use Webkul\AiAgent\Chat\Tools\GenerateContent;
use Webkul\AiAgent\DTOs\ImageProductContext;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Services\EnrichmentService;
use Webkul\AiAgent\Services\ServedModelCatalog;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeGroup;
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

/**
 * Create a channel that offers the given locale.
 *
 * @param  string  $localeCode  The locale code offered by the channel.
 * @return Channel The created channel.
 */
function makeToolLocaleScopeChannel(string $localeCode): Channel
{
    $channel = Channel::factory()->create();

    $channel->locales()->sync([Locale::where('code', $localeCode)->value('id')]);

    return $channel;
}

/**
 * Run an AI agent tool on the given context and decode its JSON answer.
 *
 * @param  class-string<PimTool>  $toolClass
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function runToolLocaleScopeTool(string $toolClass, ChatContext $context, array $arguments): array
{
    /** @var PimTool $tool */
    $tool = app($toolClass);

    return json_decode(
        $tool->register($context)->handle(new Request($arguments)),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
}

/**
 * Create an attribute family that carries only the given attributes.
 *
 * @param  array<int, Attribute|string>  $attributes  The attributes in the family.
 * @return AttributeFamily The created family.
 */
function makeToolLocaleScopeFamily(array $attributes): AttributeFamily
{
    $family = AttributeFamily::factory()->create();

    $family->familyGroups()->attach(AttributeGroup::factory()->create());

    $ids = array_map(
        fn (Attribute|string $attribute): int => $attribute instanceof Attribute
            ? $attribute->id
            : (int) Attribute::where('code', $attribute)->value('id'),
        $attributes
    );

    $family->attributeFamilyGroupMappings()->firstOrFail()->customAttributes()->attach(array_filter($ids));

    $family->refresh();

    return $family;
}

/**
 * Create an attribute with the given type and scope flags.
 *
 * @param  bool  $valuePerLocale  Whether the attribute is per locale.
 * @param  bool  $valuePerChannel  Whether the attribute is per channel.
 * @param  string  $type  The attribute type.
 * @return Attribute The created attribute.
 */
function makeToolLocaleScopeAttribute(bool $valuePerLocale, bool $valuePerChannel, string $type = 'text'): Attribute
{
    return Attribute::factory()->create([
        'type'              => $type,
        'value_per_locale'  => $valuePerLocale,
        'value_per_channel' => $valuePerChannel,
    ]);
}

it('rejects bulk_edit when the chosen channel does not support the chosen locale', function (): void {
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $family = makeToolLocaleScopeFamily(['name']);

    $product = Product::factory()->simple()->create([
        'attribute_family_id' => $family->id,
        'status'              => 1,
    ]);
    $before = $product->fresh()->values;

    $result = runToolLocaleScopeTool(
        BulkEdit::class,
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.edit', 'catalog.products.bulk_edit'],
            'de_DE',
            false,
            $englishOnlyChannel->code,
        ),
        [
            'filter_by'    => 'family',
            'filter_value' => $family->code,
            'changes_json' => json_encode(['name' => 'Deutscher Name']),
        ],
    );

    expect($result['error'] ?? '')
        ->toContain('de_DE')
        ->toContain($englishOnlyChannel->code)
        ->toContain('not enabled')
        ->and($result)->not->toHaveKey('result')
        ->and($product->fresh()->values)->toEqual($before);
});

it('refuses a bulk_edit mixing status and name on an English-only channel before changing status', function (): void {
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $family = makeToolLocaleScopeFamily(['name']);

    $product = Product::factory()->simple()->create([
        'attribute_family_id' => $family->id,
        'status'              => 1,
    ]);
    $before = $product->fresh()->values;

    $result = runToolLocaleScopeTool(
        BulkEdit::class,
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.edit', 'catalog.products.bulk_edit'],
            'de_DE',
            false,
            $englishOnlyChannel->code,
        ),
        [
            'filter_by'    => 'family',
            'filter_value' => $family->code,
            'changes_json' => json_encode(['status' => 'inactive', 'name' => 'Deutscher Name']),
        ],
    );

    expect($result['error'] ?? '')
        ->toContain('de_DE')
        ->toContain($englishOnlyChannel->code)
        ->toContain('not enabled')
        ->and($result)->not->toHaveKey('result')
        ->and((int) $product->fresh()->status)->toBe(1)
        ->and($product->fresh()->values)->toEqual($before);
});

it('refuses a bulk_edit transform on a channel-and-locale attribute on an English-only channel', function (): void {
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $family = makeToolLocaleScopeFamily(['name']);

    $product = Product::factory()->simple()->create([
        'attribute_family_id' => $family->id,
        'values'              => [
            'channel_locale_specific' => [
                $englishOnlyChannel->code => [
                    'de_DE' => ['name' => 'Alter Name'],
                ],
            ],
        ],
    ]);
    $before = $product->fresh()->values;

    $result = runToolLocaleScopeTool(
        BulkEdit::class,
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.edit', 'catalog.products.bulk_edit'],
            'de_DE',
            false,
            $englishOnlyChannel->code,
        ),
        [
            'filter_by'       => 'family',
            'filter_value'    => $family->code,
            'transforms_json' => json_encode(['name' => ['action' => 'append', 'value' => ' Neu']]),
        ],
    );

    expect($result['error'] ?? '')
        ->toContain('de_DE')
        ->toContain($englishOnlyChannel->code)
        ->toContain('not enabled')
        ->and($result)->not->toHaveKey('result')
        ->and($product->fresh()->values)->toEqual($before);
});

it('rejects bulk_edit when changes_json does not decode to an array', function (): void {
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $family = makeToolLocaleScopeFamily(['name']);

    $product = Product::factory()->simple()->create([
        'attribute_family_id' => $family->id,
        'status'              => 1,
    ]);
    $before = $product->fresh()->values;

    $result = runToolLocaleScopeTool(
        BulkEdit::class,
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.edit', 'catalog.products.bulk_edit'],
            'de_DE',
            false,
            $englishOnlyChannel->code,
        ),
        [
            'filter_by'       => 'family',
            'filter_value'    => $family->code,
            'changes_json'    => '5',
            'transforms_json' => json_encode(['name' => ['action' => 'append', 'value' => ' Neu']]),
        ],
    );

    expect($result['error'] ?? '')->toBe('changes_json and transforms_json must be JSON objects')
        ->and($result)->not->toHaveKey('result')
        ->and($product->fresh()->values)->toEqual($before);
});

it('rejects bulk_edit when transforms_json does not decode to an array next to a status change', function (): void {
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $family = makeToolLocaleScopeFamily(['name']);

    $product = Product::factory()->simple()->create([
        'attribute_family_id' => $family->id,
        'status'              => 1,
    ]);
    $before = $product->fresh()->values;

    $result = runToolLocaleScopeTool(
        BulkEdit::class,
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.edit', 'catalog.products.bulk_edit'],
            'de_DE',
            false,
            $englishOnlyChannel->code,
        ),
        [
            'filter_by'       => 'family',
            'filter_value'    => $family->code,
            'changes_json'    => json_encode(['status' => 'inactive']),
            'transforms_json' => '{not json',
        ],
    );

    expect($result['error'] ?? '')->toBe('changes_json and transforms_json must be JSON objects')
        ->and($result)->not->toHaveKey('result')
        ->and((int) $product->fresh()->status)->toBe(1)
        ->and($product->fresh()->values)->toEqual($before);
});

it('allows bulk_edit status, common, channel-only and locale-only changes on an English-only channel', function (): void {
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $common = makeToolLocaleScopeAttribute(false, false);
    $channelOnly = makeToolLocaleScopeAttribute(false, true);
    $localeOnly = makeToolLocaleScopeAttribute(true, false);
    $family = makeToolLocaleScopeFamily(['name', $common, $channelOnly, $localeOnly]);

    $product = Product::factory()->simple()->create([
        'attribute_family_id' => $family->id,
        'status'              => 1,
    ]);

    $context = aiAgentToolContext(
        ['catalog', 'catalog.products', 'catalog.products.edit', 'catalog.products.bulk_edit'],
        'de_DE',
        false,
        $englishOnlyChannel->code,
    );

    $filter = [
        'filter_by'    => 'family',
        'filter_value' => $family->code,
    ];

    $statusResult = runToolLocaleScopeTool(BulkEdit::class, $context, $filter + [
        'changes_json' => json_encode(['status' => 'inactive']),
    ]);

    expect($statusResult['result']['updated'] ?? null)->toBe(1)
        ->and((int) $product->fresh()->status)->toBe(0);

    $commonResult = runToolLocaleScopeTool(BulkEdit::class, $context, $filter + [
        'changes_json' => json_encode([$common->code => 'Allgemein']),
    ]);

    expect($commonResult['result']['updated'] ?? null)->toBe(1)
        ->and($product->fresh()->values['common'][$common->code] ?? null)->toBe('Allgemein');

    $channelResult = runToolLocaleScopeTool(BulkEdit::class, $context, $filter + [
        'changes_json' => json_encode([$channelOnly->code => 'Kanal']),
    ]);

    expect($channelResult['result']['updated'] ?? null)->toBe(1)
        ->and($product->fresh()->values['channel_specific'][$englishOnlyChannel->code][$channelOnly->code] ?? null)->toBe('Kanal');

    $localeResult = runToolLocaleScopeTool(BulkEdit::class, $context, $filter + [
        'changes_json' => json_encode([$localeOnly->code => 'Deutsch']),
    ]);

    expect($localeResult['result']['updated'] ?? null)->toBe(1)
        ->and($product->fresh()->values['locale_specific']['de_DE'][$localeOnly->code] ?? null)->toBe('Deutsch');
});

it('does not count a bulk_edit product as updated when nothing is applied', function (): void {
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $family = makeToolLocaleScopeFamily(['name']);

    $product = Product::factory()->simple()->create([
        'attribute_family_id' => $family->id,
    ]);
    $before = $product->fresh()->values;

    $result = runToolLocaleScopeTool(
        BulkEdit::class,
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.edit', 'catalog.products.bulk_edit'],
            'de_DE',
            false,
            $englishOnlyChannel->code,
        ),
        [
            'filter_by'    => 'family',
            'filter_value' => $family->code,
            'changes_json' => json_encode(['not_in_family' => 'Ignored']),
        ],
    );

    expect($result['result']['matched'] ?? null)->toBe(1)
        ->and($result['result']['updated'] ?? null)->toBe(0)
        ->and($product->fresh()->values)->toEqual($before);
});

it('writes create_product channel-locale values only to channels that support the locale', function (): void {
    $germanChannel = makeToolLocaleScopeChannel('de_DE');
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');

    $sku = 'LOCALE-SCOPE-'.random_int(10000, 99999);

    $result = runToolLocaleScopeTool(
        CreateProduct::class,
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

it('writes create_product variant text only under channels that have the conversation locale', function (): void {
    $germanChannel = makeToolLocaleScopeChannel('de_DE');
    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $localeOnly = makeToolLocaleScopeAttribute(true, false, 'textarea');
    $family = makeToolLocaleScopeFamily(['name', 'color', 'price', $localeOnly]);
    $currency = DB::table('currencies')->where('status', 1)->value('code') ?: 'USD';

    $sku = 'LOCALE-VARIANT-'.random_int(10000, 99999);
    $variantSku = $sku.'-RED';

    $result = runToolLocaleScopeTool(
        CreateProduct::class,
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.create'],
            'de_DE',
            false,
            $englishOnlyChannel->code,
        ),
        [
            'sku'              => $sku,
            'name'             => 'Parent Produkt',
            'family'           => $family->code,
            'product_type'     => 'configurable',
            'super_attributes' => 'color',
            'variants_json'    => json_encode([[
                'sku'               => $variantSku,
                'color'             => 'Red',
                'name'              => 'Variant V',
                'price'             => 12.34,
                $localeOnly->code   => 'Nur Deutsch',
            ]]),
        ],
    );

    $parentValues = Product::where('sku', $sku)->firstOrFail()->values;
    $variantValues = Product::where('sku', $variantSku)->firstOrFail()->values;

    expect($result['result']['created'] ?? null)->toBeTrue()
        ->and($result['result']['variants_created'] ?? null)->toBe(1)
        ->and(data_get($parentValues, "channel_locale_specific.{$germanChannel->code}.de_DE.name"))->toBe('Parent Produkt')
        ->and(data_get($parentValues, "channel_locale_specific.{$englishOnlyChannel->code}.en_US.name"))->toBeNull()
        ->and(data_get($variantValues, "channel_locale_specific.{$germanChannel->code}.de_DE.name"))->toBe('Variant V')
        ->and(data_get($variantValues, "channel_locale_specific.{$englishOnlyChannel->code}.en_US.name"))->toBeNull()
        ->and(data_get($variantValues, "channel_locale_specific.{$englishOnlyChannel->code}.de_DE.name"))->toBeNull()
        ->and(data_get($variantValues, "locale_specific.de_DE.{$localeOnly->code}"))->toBe('Nur Deutsch')
        ->and(data_get($variantValues, "locale_specific.en_US.{$localeOnly->code}"))->toBeNull()
        ->and(data_get($variantValues, "channel_locale_specific.{$englishOnlyChannel->code}.en_US.price.{$currency}"))->toBe('12.34');
});

it('rejects create_product when no channel supports the conversation locale', function (): void {
    makeToolLocaleScopeChannel('en_US');

    $sku = 'LOCALE-SCOPE-'.random_int(10000, 99999);

    $result = runToolLocaleScopeTool(
        CreateProduct::class,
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

it('edits the product image under the page channel and locale', function (): void {
    Image::fake();

    $this->mock(ServedModelCatalog::class, function ($mock): void {
        $mock->shouldReceive('served')->andReturn(['gpt-image-2' => 1770000000]);
    });

    $channel = makeToolLocaleScopeChannel('de_DE');
    $channel->locales()->attach(Locale::where('code', 'en_US')->value('id'));
    $imageAttribute = makeToolLocaleScopeAttribute(true, true, 'image');
    $family = makeToolLocaleScopeFamily([$imageAttribute]);
    $product = Product::factory()->simple()->create(['attribute_family_id' => $family->id]);

    $suffix = uniqid('tool-locale-scope-', true);
    $dePath = "tool-locale-scope/{$suffix}-de.png";
    $enPath = "tool-locale-scope/{$suffix}-en.png";

    Storage::disk('public')->put($dePath, 'german-source');
    Storage::disk('public')->put($enPath, 'english-source');

    $product->forceFill(['values' => [
        'channel_locale_specific' => [
            $channel->code => [
                'de_DE' => [$imageAttribute->code => $dePath],
                'en_US' => [$imageAttribute->code => $enPath],
            ],
        ],
    ]])->save();

    $context = aiAgentToolContext(
        ['catalog', 'catalog.products', 'catalog.products.edit'],
        'de_DE',
        true,
        $channel->code,
    );

    try {
        $result = runToolLocaleScopeTool(EditImage::class, $context, [
            'sku'         => $product->sku,
            'instruction' => 'Make the background white',
            'attribute'   => $imageAttribute->code,
        ]);

        $values = $product->fresh()->values;

        expect($result['result']['saved_to_product'] ?? null)->toBeTrue()
            ->and(data_get($values, "channel_locale_specific.{$channel->code}.de_DE.{$imageAttribute->code}"))
            ->not->toBe($dePath)
            ->and(data_get($values, "channel_locale_specific.{$channel->code}.en_US.{$imageAttribute->code}"))
            ->toBe($enPath);
    } finally {
        if (isset($result['result']['download_url'])) {
            @unlink(storage_path('app/public/ai-agent/edited/'.basename((string) $result['result']['download_url'])));
        }

        Storage::disk('public')->delete([$dePath, $enPath]);
        Storage::disk('public')->deleteDirectory('product/'.$product->id);
    }
});

it('refuses edit_image for a channel-and-locale image when the channel does not have the locale', function (): void {
    Image::fake();

    $englishOnlyChannel = makeToolLocaleScopeChannel('en_US');
    $imageAttribute = makeToolLocaleScopeAttribute(true, true, 'image');
    $family = makeToolLocaleScopeFamily([$imageAttribute]);
    $product = Product::factory()->simple()->create([
        'attribute_family_id' => $family->id,
        'values'              => [
            'channel_locale_specific' => [
                $englishOnlyChannel->code => [
                    'en_US' => [$imageAttribute->code => 'missing.png'],
                ],
            ],
        ],
    ]);
    $before = $product->fresh()->values;

    $result = runToolLocaleScopeTool(
        EditImage::class,
        aiAgentToolContext(
            ['catalog', 'catalog.products', 'catalog.products.edit'],
            'de_DE',
            true,
            $englishOnlyChannel->code,
        ),
        [
            'sku'         => $product->sku,
            'instruction' => 'Make the background white',
            'attribute'   => $imageAttribute->code,
        ],
    );

    expect($result['error'] ?? '')
        ->toContain('de_DE')
        ->toContain($englishOnlyChannel->code)
        ->toContain('not enabled')
        ->and($product->fresh()->values)->toEqual($before);

    Image::assertNothingGenerated();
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

    $result = runToolLocaleScopeTool(GenerateContent::class, $context, ['sku' => $product->sku]);

    expect($result['error'] ?? '')
        ->toContain('de_DE')
        ->toContain($englishOnlyChannel->code)
        ->toContain('not enabled')
        ->and($product->fresh()->values)->toEqual($before);
});
