<?php

use Mockery\MockInterface;
use Webkul\AiAgent\Services\ServedModelCatalog;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Services\ModelDiscovery;

/**
 * Build an unsaved OpenAI platform holding an API key.
 *
 * @param  array<string, mixed>  $attributes
 */
function servedCatalogPlatform(array $attributes = []): MagicAIPlatform
{
    $platform = new MagicAIPlatform;

    $platform->forceFill(array_merge([
        'id'         => 31,
        'label'      => 'Platform',
        'provider'   => 'openai',
        'api_key'    => 'sk-test',
        'api_url'    => null,
        'models'     => 'gpt-5.4',
        'updated_at' => '2026-11-30 10:00:00',
    ], $attributes));

    return $platform;
}

/**
 * Build a discovery answer listing the given models with their release timestamps.
 *
 * @param  array<string, int|null>  $released
 * @return array{models: list<string>, released: array<string, int|null>, api_url: string}
 */
function servedCatalogDiscovery(array $released): array
{
    return ['models' => array_keys($released), 'released' => $released, 'api_url' => ''];
}

it('asks the provider once and caches its listing', function (): void {
    $this->mock(ModelDiscovery::class, function (MockInterface $mock): void {
        $mock->shouldReceive('discover')->once()->andReturn(servedCatalogDiscovery(['gpt-image-2' => 1770000000]));
    });

    $catalog = app(ServedModelCatalog::class);

    expect($catalog->served(servedCatalogPlatform()))->toBe(['gpt-image-2' => 1770000000])
        ->and($catalog->served(servedCatalogPlatform()))->toBe(['gpt-image-2' => 1770000000]);
});

it('asks the provider again after the listing is forgotten', function (): void {
    $this->mock(ModelDiscovery::class, function (MockInterface $mock): void {
        $mock->shouldReceive('discover')->twice()->andReturn(
            servedCatalogDiscovery(['gpt-image-1' => 1745000000]),
            servedCatalogDiscovery(['gpt-image-2' => 1770000000]),
        );
    });

    $catalog = app(ServedModelCatalog::class);
    $catalog->served(servedCatalogPlatform());
    $catalog->forget(servedCatalogPlatform());

    expect($catalog->served(servedCatalogPlatform()))->toBe(['gpt-image-2' => 1770000000]);
});

it('asks the provider again once the platform is edited', function (): void {
    $this->mock(ModelDiscovery::class, function (MockInterface $mock): void {
        $mock->shouldReceive('discover')->twice()->andReturn(servedCatalogDiscovery(['gpt-image-2' => 1770000000]));
    });

    $catalog = app(ServedModelCatalog::class);
    $catalog->served(servedCatalogPlatform());

    expect($catalog->served(servedCatalogPlatform(['updated_at' => '2026-11-30 11:00:00'])))->toBe(['gpt-image-2' => 1770000000]);
});

it('reports an unreachable provider as unknown and waits before asking again', function (): void {
    config(['ai-agent.model_catalog.retry_after' => 60, 'ai-agent.model_catalog.cache_ttl' => 21600]);

    $this->mock(ModelDiscovery::class, function (MockInterface $mock): void {
        $mock->shouldReceive('discover')->twice()->andReturnUsing(
            fn (): never => throw new RuntimeException('Connection refused'),
            fn (): array => servedCatalogDiscovery(['gpt-image-2' => 1770000000]),
        );
    });

    $catalog = app(ServedModelCatalog::class);

    expect($catalog->served(servedCatalogPlatform()))->toBeNull()
        ->and($catalog->served(servedCatalogPlatform()))->toBeNull();

    $this->travel(61)->seconds();

    expect($catalog->served(servedCatalogPlatform()))->toBe(['gpt-image-2' => 1770000000]);
});

it('keeps a served listing past the retry delay of an unreachable provider', function (): void {
    config(['ai-agent.model_catalog.retry_after' => 60, 'ai-agent.model_catalog.cache_ttl' => 21600]);

    $this->mock(ModelDiscovery::class, function (MockInterface $mock): void {
        $mock->shouldReceive('discover')->once()->andReturn(servedCatalogDiscovery(['gpt-image-2' => 1770000000]));
    });

    $catalog = app(ServedModelCatalog::class);
    $catalog->served(servedCatalogPlatform());

    $this->travel(61)->seconds();

    expect($catalog->served(servedCatalogPlatform()))->toBe(['gpt-image-2' => 1770000000]);
});

it('does not ask the provider for a platform without an API key', function (): void {
    $this->mock(ModelDiscovery::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('discover');
    });

    expect(app(ServedModelCatalog::class)->served(servedCatalogPlatform(['api_key' => null])))->toBeNull();
});
