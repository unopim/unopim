<?php

namespace Webkul\AiAgent\DTOs;

use Webkul\MagicAI\Enums\AiProvider;
use Webkul\MagicAI\Models\MagicAIPlatform;

/**
 * Configuration DTO for an AI provider credential.
 * Constructed from the Credential model for type-safe passing
 * to the HTTP client and service layer.
 */
final readonly class CredentialConfig
{
    /**
     * @param  int  $id  Credential record ID
     * @param  string  $label  Human-readable label
     * @param  string  $provider  AI provider name (openai, anthropic, etc.)
     * @param  string  $apiUrl  Base API URL
     * @param  string  $apiKey  API key / token
     * @param  string  $model  Model identifier (gpt-4, claude-3, etc.)
     * @param  array<string, mixed>  $extras  Provider-specific configuration
     */
    public function __construct(
        public int $id,
        public string $label,
        public string $provider,
        public string $apiUrl,
        public string $apiKey,
        public string $model,
        public array $extras = [],
    ) {}

    /**
     * Create from a Credential model (or array).
     *
     * @param  array<string, mixed>|object  $credential
     */
    public static function fromModel(object|array $credential): self
    {
        $data = is_array($credential) ? $credential : $credential->toArray();

        return new self(
            id: (int) ($data['id'] ?? 0),
            label: (string) ($data['label'] ?? ''),
            provider: (string) ($data['provider'] ?? 'openai'),
            apiUrl: (string) ($data['apiUrl'] ?? ''),
            apiKey: (string) ($data['apiKey'] ?? ''),
            model: (string) ($data['model'] ?? ''),
            extras: (array) ($data['extras'] ?? []),
        );
    }

    /**
     * Create from a Magic AI platform, calling the given model.
     */
    public static function fromPlatform(MagicAIPlatform $platform, string $model): self
    {
        return new self(
            id: $platform->id,
            label: (string) $platform->label,
            provider: (string) $platform->provider,
            apiUrl: $platform->api_url ?: AiProvider::from($platform->provider)->defaultUrl(),
            apiKey: (string) $platform->api_key,
            model: $model,
        );
    }
}
