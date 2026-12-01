<?php

use Illuminate\Support\Facades\DB;
use Laravel\Ai\Image;
use Laravel\Ai\Tools\Request;
use Mockery\MockInterface;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Tools\EditImage;
use Webkul\AiAgent\Chat\Tools\GenerateImage;
use Webkul\AiAgent\Services\ServedModelCatalog;
use Webkul\Core\RequestMemo;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Repository\MagicAIPlatformRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Build an unsaved platform with the given attributes.
 *
 * @param  array<string, mixed>  $attributes
 */
function imagePlatform(array $attributes): MagicAIPlatform
{
    $platform = new MagicAIPlatform;

    $platform->forceFill(array_merge([
        'id'      => 1,
        'label'   => 'Platform',
        'status'  => 1,
        'api_url' => null,
    ], $attributes));

    return $platform;
}

/**
 * Build a chat context running on the platform with the given chat model.
 */
function imageChatContext(MagicAIPlatform $platform, string $model = ''): ChatContext
{
    $reflection = new ReflectionClass(ChatContext::class);

    /** @var ChatContext $context */
    $context = $reflection->newInstanceWithoutConstructor();

    $reflection->getProperty('platform')->setValue($context, $platform);
    $reflection->getProperty('model')->setValue($context, $model);

    return $context;
}

/**
 * Store an image generation setting and drop the memoized config.
 */
function setImageGenerationConfig(string $code, string $value): void
{
    DB::table('core_config')->updateOrInsert(
        ['code' => $code],
        ['value' => $value, 'updated_at' => now(), 'created_at' => now()],
    );

    app(RequestMemo::class)->forget('core_config.');
}

/**
 * Make the provider list the given models with their release timestamps, or be unreachable when null.
 *
 * @param  array<string, int|null>|null  $served
 */
function serveImagePlatformModels(?array $served): void
{
    $catalog = Mockery::mock(ServedModelCatalog::class);
    $catalog->shouldReceive('served')->andReturn($served);
    $catalog->shouldReceive('forget');

    app()->instance(ServedModelCatalog::class, $catalog);
}

/**
 * Make the provider list the given models and expect the listing to be forgotten the given number of times.
 *
 * @param  array<string, int|null>  $served
 */
function expectServedImageModelsForgotten(array $served, int $times): void
{
    $catalog = Mockery::mock(ServedModelCatalog::class);
    $catalog->shouldReceive('served')->andReturn($served);
    $catalog->shouldReceive('forget')->times($times);

    app()->instance(ServedModelCatalog::class, $catalog);
}

/**
 * Run the generate_image tool on the conversation platform and decode its answer.
 *
 * @return array<string, mixed>
 */
function runGenerateImageTool(ChatContext $context): array
{
    setImageGenerationConfig('general.magic_ai.image_generation.ai_platform', '0');
    setImageGenerationConfig('general.magic_ai.image_generation.ai_model', '');

    $answer = (new GenerateImage)->register($context)->handle(new Request(['prompt' => 'A red coffee mug on a white background']));

    return json_decode($answer, true, 512, JSON_THROW_ON_ERROR);
}

/**
 * Run the edit_image tool on a product with an uploaded source image and decode its answer.
 *
 * @return array<string, mixed>
 */
function runEditImageTool(ChatContext $context, ?EditImage $tool = null): array
{
    setImageGenerationConfig('general.magic_ai.image_generation.ai_platform', '0');
    setImageGenerationConfig('general.magic_ai.image_generation.ai_model', '');

    $product = Product::factory()->simple()->create();

    $source = tempnam(sys_get_temp_dir(), 'edit-source').'.png';
    imagepng(imagecreatetruecolor(4, 4), $source);

    $context = new ChatContext(
        message: $context->message,
        history: [],
        productId: null,
        productSku: null,
        productName: null,
        locale: $context->locale,
        channel: $context->channel,
        platform: $context->platform,
        model: $context->model,
        uploadedImagePaths: [$source],
        user: $context->user,
    );

    try {
        $answer = ($tool ?? new EditImage)->register($context)->handle(new Request(['sku' => $product->sku, 'instruction' => 'Make the background white']));
    } finally {
        @unlink($source);
    }

    return json_decode($answer, true, 512, JSON_THROW_ON_ERROR);
}

it('falls back to the conversation platform when no image platform is configured', function (): void {
    setImageGenerationConfig('general.magic_ai.image_generation.ai_platform', '0');

    $chatPlatform = imagePlatform(['id' => 7, 'provider' => 'openai', 'models' => 'gpt-image-1']);

    expect((new GenerateImage)->resolveImagePlatform(imageChatContext($chatPlatform))->id)->toBe(7);
});

it('uses the configured image platform instead of the chat platform', function (): void {
    setImageGenerationConfig('general.magic_ai.image_generation.ai_platform', '405');

    $chatPlatform = imagePlatform(['id' => 7, 'provider' => 'groq', 'models' => 'gpt-oss-120b']);
    $imagePlatform = imagePlatform(['id' => 405, 'provider' => 'openai', 'models' => 'gpt-image-1']);

    $this->mock(MagicAIPlatformRepository::class, function (MockInterface $mock) use ($imagePlatform): void {
        $mock->shouldReceive('find')->with(405)->andReturn($imagePlatform);
    });

    $resolved = (new GenerateImage)->resolveImagePlatform(imageChatContext($chatPlatform));

    expect($resolved->id)->toBe(405);
    expect($resolved->provider)->toBe('openai');
});

it('edits images on the configured image platform instead of the chat platform', function (): void {
    setImageGenerationConfig('general.magic_ai.image_generation.ai_platform', '405');

    $chatPlatform = imagePlatform(['id' => 7, 'provider' => 'groq', 'models' => 'gpt-oss-120b']);
    $imagePlatform = imagePlatform(['id' => 405, 'provider' => 'openai', 'models' => 'gpt-image-2']);

    $this->mock(MagicAIPlatformRepository::class, function (MockInterface $mock) use ($imagePlatform): void {
        $mock->shouldReceive('find')->with(405)->andReturn($imagePlatform);
    });

    expect((new EditImage)->resolveImagePlatform(imageChatContext($chatPlatform))->id)->toBe(405);
});

it('ignores a configured image platform that cannot generate images', function (): void {
    setImageGenerationConfig('general.magic_ai.image_generation.ai_platform', '9');

    $chatPlatform = imagePlatform(['id' => 7, 'provider' => 'openai', 'models' => 'gpt-image-1']);
    $textOnly = imagePlatform(['id' => 9, 'provider' => 'groq', 'models' => 'gpt-oss-120b']);

    $this->mock(MagicAIPlatformRepository::class, function (MockInterface $mock) use ($textOnly): void {
        $mock->shouldReceive('find')->with(9)->andReturn($textOnly);
    });

    expect((new GenerateImage)->resolveImagePlatform(imageChatContext($chatPlatform))->id)->toBe(7);
});

it('ignores a disabled image platform', function (): void {
    setImageGenerationConfig('general.magic_ai.image_generation.ai_platform', '11');

    $chatPlatform = imagePlatform(['id' => 7, 'provider' => 'openai', 'models' => 'gpt-image-1']);
    $disabled = imagePlatform(['id' => 11, 'provider' => 'openai', 'models' => 'gpt-image-1', 'status' => 0]);

    $this->mock(MagicAIPlatformRepository::class, function (MockInterface $mock) use ($disabled): void {
        $mock->shouldReceive('find')->with(11)->andReturn($disabled);
    });

    expect((new GenerateImage)->resolveImagePlatform(imageChatContext($chatPlatform))->id)->toBe(7);
});

it('scopes the image platform credentials instead of mutating provider config', function (): void {
    $source = file_get_contents(base_path('packages/Webkul/AiAgent/src/Chat/Tools/GenerateImage.php'));

    expect($source)->toContain('ScopedProviderConfig::run');
    expect($source)->not->toContain('config(["ai.providers.');
    expect($source)->not->toContain('config($originalConfig)');
});

it('prefers the configured image model while the provider serves it', function (): void {
    setImageGenerationConfig('general.magic_ai.image_generation.ai_model', 'gpt-image-1.5');
    serveImagePlatformModels(['gpt-image-1.5' => 1765000000, 'gpt-image-2' => 1770000000]);

    $platform = imagePlatform(['provider' => 'openai', 'models' => 'gpt-image-1.5,gpt-image-2']);

    expect((new GenerateImage)->resolveImageModel(imageChatContext($platform), $platform))->toBe('gpt-image-1.5')
        ->and((new EditImage)->resolveImageModel(imageChatContext($platform), $platform))->toBe('gpt-image-1.5');
});

it('skips a configured image model the provider no longer serves', function (): void {
    setImageGenerationConfig('general.magic_ai.image_generation.ai_model', 'dall-e-3');
    serveImagePlatformModels(['gpt-5.4' => 1772000000, 'gpt-image-2' => 1770000000]);

    $platform = imagePlatform(['provider' => 'openai', 'models' => 'gpt-5.4,dall-e-3']);

    expect((new GenerateImage)->resolveImageModel(imageChatContext($platform), $platform))->toBe('gpt-image-2')
        ->and((new EditImage)->resolveImageModel(imageChatContext($platform), $platform))->toBe('gpt-image-2');
});

dataset('image model choices', [
    'the newest served image model the platform saved' => [
        'openai', 'gpt-5.4', 'gpt-5.4,gpt-image-1,gpt-image-2',
        ['gpt-5.4' => 1772000000, 'gpt-image-1' => 1745000000, 'gpt-image-2' => 1770000000],
        'gpt-image-2',
    ],
    'a saved model the provider no longer serves is skipped' => [
        'openai', 'gpt-5.4', 'gpt-5.4,dall-e-3,gpt-image-1.5',
        ['gpt-5.4' => 1772000000, 'gpt-image-1.5' => 1765000000],
        'gpt-image-1.5',
    ],
    'a served image model the platform did not save, never a video model' => [
        'openai', 'gpt-5.4', 'gpt-5.4',
        ['gpt-5.4' => 1772000000, 'gpt-image-2' => 1770000000, 'sora-2' => 1771000000],
        'gpt-image-2',
    ],
    'an image model chosen as the chat model' => [
        'openai', 'gpt-image-1.5', 'gpt-image-1.5,gpt-image-2',
        ['gpt-image-1.5' => 1765000000, 'gpt-image-2' => 1770000000],
        'gpt-image-1.5',
    ],
    'a chat model the provider no longer serves is skipped' => [
        'openai', 'dall-e-3', 'dall-e-3,gpt-image-2',
        ['gpt-image-2' => 1770000000],
        'gpt-image-2',
    ],
    'gemini never returns the text chat model' => [
        'gemini', 'gemini-3-flash', 'gemini-3-flash,gemini-3.1-flash-image',
        ['gemini-3-flash' => null, 'gemini-3.1-flash-image' => null],
        'gemini-3.1-flash-image',
    ],
    'gemini finds nano banana the provider serves' => [
        'gemini', 'gemini-3-flash', 'gemini-3-flash',
        ['gemini-3-flash' => null, 'gemini-nano-banana-2.1' => null, 'veo-3.1-generate-preview' => null],
        'gemini-nano-banana-2.1',
    ],
    'gemini ranks by version when the provider reports no release dates' => [
        'gemini', 'gemini-3-flash', 'gemini-3-flash,gemini-2.5-flash-image,gemini-3.1-flash-image',
        ['gemini-3-flash' => null, 'gemini-2.5-flash-image' => null, 'gemini-3.1-flash-image' => null],
        'gemini-3.1-flash-image',
    ],
    'xai drops grok-2-image once the provider stops serving it' => [
        'xai', 'grok-4', 'grok-4,grok-2-image',
        ['grok-4' => 1760000000, 'grok-imagine-image' => 1761000000],
        'grok-imagine-image',
    ],
    'xai never returns a video model' => [
        'xai', 'grok-4', 'grok-4,grok-imagine-video',
        ['grok-4' => 1760000000, 'grok-imagine-video' => 1765000000, 'grok-imagine-image' => 1761000000],
        'grok-imagine-image',
    ],
    'an unreachable provider falls back to the newest saved image model' => [
        'openai', 'gpt-5.4', 'gpt-5.4,gpt-image-1.5,gpt-image-2',
        null,
        'gpt-image-2',
    ],
]);

it('picks a served image model for image generation', function (string $provider, string $chatModel, string $models, ?array $served, string $expected): void {
    serveImagePlatformModels($served);

    $platform = imagePlatform(['provider' => $provider, 'models' => $models]);

    expect((new GenerateImage)->resolveImageModel(imageChatContext($platform, $chatModel), $platform))->toBe($expected);
})->with('image model choices');

it('picks a served image model for image editing', function (string $provider, string $chatModel, string $models, ?array $served, string $expected): void {
    serveImagePlatformModels($served);

    $platform = imagePlatform(['provider' => $provider, 'models' => $models]);

    expect((new EditImage)->resolveImageModel(imageChatContext($platform, $chatModel), $platform))->toBe($expected);
})->with('image model choices');

it('ignores the chat model of another platform when a dedicated image platform is set', function (): void {
    serveImagePlatformModels(['grok-4' => 1760000000, 'grok-imagine-image' => 1761000000]);

    $chatPlatform = imagePlatform(['id' => 7, 'provider' => 'gemini', 'models' => 'gemini-2.5-flash-image']);
    $imagePlatform = imagePlatform(['id' => 405, 'provider' => 'xai', 'models' => 'grok-4']);

    expect((new GenerateImage)->resolveImageModel(imageChatContext($chatPlatform, 'gemini-2.5-flash-image'), $imagePlatform))
        ->toBe('grok-imagine-image');
});

it('keeps a managed platform on its saved models', function (): void {
    serveImagePlatformModels(['gpt-5.4' => 1772000000, 'gpt-image-2' => 1770000000]);

    $platform = imagePlatform(['provider' => 'openai', 'models' => 'gpt-5.4', 'is_managed' => 1]);

    expect(fn (): string => (new GenerateImage)->resolveImageModel(imageChatContext($platform, 'gpt-5.4'), $platform))
        ->toThrow(RuntimeException::class, trans('ai-agent::app.common.no-image-model', ['platform' => 'Platform']));
});

it('reports a platform without any served image model instead of sending a text model', function (): void {
    serveImagePlatformModels(['grok-4' => 1760000000, 'grok-imagine-video' => 1765000000]);

    $platform = imagePlatform(['provider' => 'xai', 'models' => 'grok-4']);

    expect(fn (): string => (new EditImage)->resolveImageModel(imageChatContext($platform, 'grok-4'), $platform))
        ->toThrow(RuntimeException::class, trans('ai-agent::app.common.no-image-model', ['platform' => 'Platform']));
});

it('reports the image model it generated with and keeps the served models cached', function (): void {
    Image::fake();
    expectServedImageModelsForgotten(['gpt-4o' => 1715000000, 'gpt-image-2' => 1770000000], 0);

    $result = runGenerateImageTool(aiAgentToolContext(['catalog', 'catalog.products', 'catalog.products.edit']));

    @unlink(storage_path('app/public/ai-agent/generated/'.$result['result']['filename']));

    expect($result['result']['generated'])->toBeTrue()
        ->and($result['result']['model'])->toBe('gpt-image-2');
});

it('forgets the served models when the provider rejects the image call', function (): void {
    Image::fake(fn (): never => throw new RuntimeException('The model gpt-image-2 does not exist.'));
    expectServedImageModelsForgotten(['gpt-4o' => 1715000000, 'gpt-image-2' => 1770000000], 1);

    $result = runGenerateImageTool(aiAgentToolContext(['catalog', 'catalog.products', 'catalog.products.edit']));

    expect($result['error'])->toBe('Image generation failed: The model gpt-image-2 does not exist.');
});

it('reports a platform without an image model without asking the provider again', function (): void {
    Image::fake();
    expectServedImageModelsForgotten(['gpt-4o' => 1715000000], 0);

    $context = aiAgentToolContext(['catalog', 'catalog.products', 'catalog.products.edit']);

    $result = runGenerateImageTool($context);

    expect($result['error'])->toBe(trans('ai-agent::app.common.no-image-model', ['platform' => (string) $context->platform->label]));

    Image::assertNothingGenerated();
});

it('keeps the served models cached when attaching the generated image fails', function (): void {
    Image::fake();
    expectServedImageModelsForgotten(['gpt-4o' => 1715000000, 'gpt-image-2' => 1770000000], 0);

    $this->mock(ProductRepository::class, function (MockInterface $mock): void {
        $mock->shouldReceive('findOneByField')->andThrow(new RuntimeException('Database is read only.'));
    });

    setImageGenerationConfig('general.magic_ai.image_generation.ai_platform', '0');
    setImageGenerationConfig('general.magic_ai.image_generation.ai_model', '');

    $answer = (new GenerateImage)->register(aiAgentToolContext(['catalog', 'catalog.products', 'catalog.products.edit']))
        ->handle(new Request(['prompt' => 'A red coffee mug', 'sku' => 'any-sku']));

    expect(json_decode($answer, true)['error'])->toBe('Image generation failed: Database is read only.');
});

it('reports the image model it edited with and keeps the served models cached', function (): void {
    Image::fake();
    expectServedImageModelsForgotten(['gpt-4o' => 1715000000, 'gpt-image-2' => 1770000000], 0);

    $result = runEditImageTool(aiAgentToolContext(['catalog', 'catalog.products', 'catalog.products.edit']));

    @unlink(storage_path('app/public/ai-agent/edited/'.basename((string) $result['result']['download_url'])));

    expect($result['result']['edited'])->toBeTrue()
        ->and($result['result']['model'])->toBe('gpt-image-2');

    Image::assertGenerated(fn (): bool => true);
});

it('forgets the served models when the provider rejects the edit call', function (): void {
    Image::fake(fn (): never => throw new RuntimeException('The model gpt-image-2 does not exist.'));
    expectServedImageModelsForgotten(['gpt-4o' => 1715000000, 'gpt-image-2' => 1770000000], 1);

    $result = runEditImageTool(aiAgentToolContext(['catalog', 'catalog.products', 'catalog.products.edit']));

    expect($result['error'])->toBe('Image editing failed: The model gpt-image-2 does not exist.');
});

it('keeps the served models cached when saving the edited image fails', function (): void {
    Image::fake();
    expectServedImageModelsForgotten(['gpt-4o' => 1715000000, 'gpt-image-2' => 1770000000], 0);

    $tool = new class extends EditImage
    {
        public function saveToProduct($product, $attribute, int $imageIndex, string $scope, string $tempPath, $repo): array
        {
            @unlink($tempPath);

            throw new RuntimeException('Disk is full.');
        }
    };

    $result = runEditImageTool(aiAgentToolContext(['catalog', 'catalog.products', 'catalog.products.edit']), $tool);

    expect($result['error'])->toBe('Image editing failed: Disk is full.');
});
