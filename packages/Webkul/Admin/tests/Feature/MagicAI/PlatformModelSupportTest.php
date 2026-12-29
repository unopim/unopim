<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Webkul\MagicAI\Enums\AiProvider;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Services\ModelDiscovery;
use Webkul\MagicAI\Support\ModelRecommender;

it('never restores unsupported models when discovery has no other candidates', function (string $model): void {
    expect(ModelRecommender::chatCapable([$model]))->toBe([])
        ->and(ModelRecommender::recommend([$model]))->toBe([])
        ->and(ModelRecommender::textModels([$model]))->toBe([]);
})->with([
    'gpt-live-1.1', 'gpt-5-live', 'gemini-live-2.5-flash', 'mistral-voice',
    'gpt-4o-realtime-preview', 'gemini-2.5-flash-native-audio', 'whisper-1',
    'text-davinci-003', 'gpt-4-32k', 'openai/gpt-4-32k-0613', 'gpt-4-vision-preview',
    'claude-2.1', 'gemini-pro-vision',
]);

it('checks unsupported families only in the model name', function (): void {
    expect(ModelRecommender::supportedModels(['live/team-chat', 'openai/gpt-4-32k']))->toBe(['live/team-chat']);
});

it('returns no models or recommendations for an inactive-only catalog', function (): void {
    $this->loginAsAdmin();

    $client = new Client(['handler' => new MockHandler([
        new Response(200, [], json_encode(['data' => [['id' => 'team-chat', 'status' => 'inactive']]])),
    ])]);

    $this->mock(ModelDiscovery::class)->shouldReceive('discover')->once()
        ->andReturn(AiProvider::Mistral->discoverModels('test-key', null, $client));

    $this->postJson(route('admin.magic_ai.platform.fetch_models'), ['provider' => 'mistral', 'api_key' => 'test-key'])
        ->assertOk()
        ->assertJsonPath('models', [])
        ->assertJsonPath('recommended', []);
});

it('filters both the visible list and defaults while keeping chat and image models', function (): void {
    $this->loginAsAdmin();

    $this->mock(ModelDiscovery::class)->shouldReceive('discover')->once()->andReturn([
        'models'   => ['gpt-live-1', 'gpt-4-32k', 'gpt-4o-mini', 'gpt-image-1'],
        'released' => ['gpt-live-1' => 999999],
        'api_url'  => 'https://api.openai.com/v1',
    ]);

    $this->postJson(route('admin.magic_ai.platform.fetch_models'), ['provider' => 'openai', 'api_key' => 'test-key'])
        ->assertOk()
        ->assertJsonPath('models', ['gpt-4o-mini', 'gpt-image-1'])
        ->assertJsonPath('recommended', ['gpt-4o-mini', 'gpt-image-1']);
});

it('rejects unsupported manual entries on create, connection test and edit', function (): void {
    $this->loginAsAdmin();

    $data = ['label' => 'Test', 'provider' => 'openai', 'models' => 'gpt-4o, ~GPT-5-LIVE, text-davinci-003'];

    $this->postJson(route('admin.magic_ai.platform.store'), $data)
        ->assertJsonValidationErrors('models')
        ->assertJsonPath('errors.models.0', fn (string $message): bool => str_contains($message, 'GPT-5-LIVE, text-davinci-003'));

    $this->postJson(route('admin.magic_ai.platform.test'), $data)->assertJsonValidationErrors('models');

    $platform = MagicAIPlatform::create(['models' => 'gpt-4o', 'api_key' => 'test-key'] + $data);

    $this->putJson(route('admin.magic_ai.platform.update', $platform->id), $data + ['api_key' => '********'])
        ->assertJsonValidationErrors('models');

    expect($platform->refresh()->models)->toBe('gpt-4o');
});
