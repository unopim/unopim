<?php

namespace Webkul\AiAgent\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Webkul\MagicAI\Enums\AiProvider;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Services\ModelDiscovery;

/**
 * The models a platform's provider serves right now, read from its model listing.
 *
 * A provider stops listing a model once it shuts the model down, so the listing
 * tells current models from retired ones without a hardcoded list. The answer is
 * cached per platform for `ai-agent.model_catalog.cache_ttl` seconds, and an
 * unreachable provider is asked again after `ai-agent.model_catalog.retry_after`.
 */
class ServedModelCatalog
{
    public function __construct(
        protected ModelDiscovery $modelDiscovery,
        protected CacheRepository $cache,
    ) {}

    /**
     * Get the served models keyed by id with their release timestamps, or null when the provider cannot be asked.
     *
     * @return array<string, int|null>|null
     */
    public function served(MagicAIPlatform $platform): ?array
    {
        $key = $this->cacheKey($platform);
        $released = $this->cache->get($key);

        if (! is_array($released)) {
            $released = $this->fetch($platform);

            $this->cache->put($key, $released, $released === []
                ? (int) config('ai-agent.model_catalog.retry_after', 300)
                : (int) config('ai-agent.model_catalog.cache_ttl', 21600));
        }

        return $released === [] ? null : $released;
    }

    /**
     * Drop the cached listing so the next lookup asks the provider again.
     */
    public function forget(MagicAIPlatform $platform): void
    {
        $this->cache->forget($this->cacheKey($platform));
    }

    /**
     * Ask the provider for its models, returning an empty list when it cannot be asked.
     *
     * @return array<string, int|null>
     */
    protected function fetch(MagicAIPlatform $platform): array
    {
        $provider = AiProvider::tryFrom((string) $platform->provider);
        $apiKey = $platform->safeApiKey();

        if (! $provider instanceof AiProvider || $apiKey === null || $apiKey === '') {
            return [];
        }

        try {
            return $this->modelDiscovery->discover($provider, $apiKey, $platform->api_url ?: null)['released'];
        } catch (\Exception) {
            return [];
        }
    }

    /**
     * Build the cache key, which changes whenever the platform is edited.
     */
    protected function cacheKey(MagicAIPlatform $platform): string
    {
        return 'ai-agent.served-models.'.$platform->id.'.'.hash('xxh128', implode('|', [
            $platform->provider,
            $platform->api_url,
            $platform->updated_at,
        ]));
    }
}
