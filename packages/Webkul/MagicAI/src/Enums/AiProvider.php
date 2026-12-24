<?php

namespace Webkul\MagicAI\Enums;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use Laravel\Ai\Enums\Lab;
use Psr\Http\Message\ResponseInterface;
use Webkul\Webhook\Validators\SafeWebhookUrl;

enum AiProvider: string
{
    case OpenAI = 'openai';
    case Anthropic = 'anthropic';
    case Gemini = 'gemini';
    case Groq = 'groq';
    case Ollama = 'ollama';
    case XAI = 'xai';
    case Mistral = 'mistral';
    case DeepSeek = 'deepseek';
    case Azure = 'azure';
    case OpenRouter = 'openrouter';
    case Concentrate = 'concentrate';
    case Custom = 'custom';

    public function toLab(): Lab
    {
        return match ($this) {
            self::OpenAI      => Lab::OpenAI,
            self::Anthropic   => Lab::Anthropic,
            self::Gemini      => Lab::Gemini,
            self::Groq        => Lab::Groq,
            self::Ollama      => Lab::Ollama,
            self::XAI         => Lab::xAI,
            self::Mistral     => Lab::Mistral,
            self::DeepSeek    => Lab::DeepSeek,
            self::Azure       => Lab::Azure,
            self::OpenRouter  => Lab::OpenRouter,
            self::Concentrate => Lab::OpenAICompatible,
            // Custom providers (Cerebras, Together, Fireworks, Perplexity,
            // DeepInfra, etc.) implement OpenAI's /chat/completions endpoint,
            // which laravel/ai's dedicated OpenAI-compatible driver speaks.
            self::Custom => Lab::OpenAICompatible,
        };
    }

    public function supportsImages(): bool
    {
        return in_array($this, [
            self::OpenAI,
            self::Gemini,
            self::XAI,
        ]);
    }

    /**
     * Whether laravel/ai exposes an embeddings API for this provider's driver.
     */
    public function supportsEmbeddings(): bool
    {
        return in_array($this, [
            self::OpenAI,
            self::Gemini,
            self::Mistral,
            self::Ollama,
            self::Azure,
            self::OpenRouter,
        ]);
    }

    /**
     * The vector size of a provider whose embeddings API ignores the requested
     * size (laravel/ai's Mistral gateway never sends it), or null when honoured.
     */
    public function fixedEmbeddingDimensions(): ?int
    {
        return match ($this) {
            self::Mistral => 1024,
            default       => null,
        };
    }

    public function defaultUrl(): string
    {
        return match ($this) {
            self::OpenAI      => 'https://api.openai.com/v1',
            self::Anthropic   => 'https://api.anthropic.com/v1',
            self::Gemini      => 'https://generativelanguage.googleapis.com/v1beta',
            self::Groq        => 'https://api.groq.com/openai/v1',
            self::Ollama      => 'http://localhost:11434',
            self::XAI         => 'https://api.x.ai/v1',
            self::Mistral     => 'https://api.mistral.ai/v1',
            self::DeepSeek    => 'https://api.deepseek.com',
            self::Azure       => '',
            self::OpenRouter  => 'https://openrouter.ai/api/v1',
            self::Concentrate => 'https://api.concentrate.ai/v1',
            self::Custom      => '',
        };
    }

    /**
     * Whether a base URL is the built-in local Ollama daemon, the one documented
     * exception to the public-address rule for platform URLs.
     */
    public function isLocalOllamaDefault(?string $apiUrl): bool
    {
        return $this === self::Ollama
            && ($apiUrl === null || $apiUrl === '' || rtrim($apiUrl, '/') === $this->defaultUrl());
    }

    public function configKey(): string
    {
        return match ($this) {
            self::OpenRouter  => 'openrouter',
            self::Concentrate => 'openai-compatible',
            // Custom routes through laravel/ai's OpenAI-compatible driver, so
            // its api_url override must land in that config namespace.
            self::Custom => 'openai-compatible',
            default      => $this->value,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::OpenAI      => 'OpenAI',
            self::Anthropic   => 'Anthropic',
            self::Gemini      => 'Google Gemini',
            self::Groq        => 'Groq',
            self::Ollama      => 'Ollama',
            self::XAI         => 'xAI (Grok)',
            self::Mistral     => 'Mistral',
            self::DeepSeek    => 'DeepSeek',
            self::Azure       => 'Azure OpenAI',
            self::OpenRouter  => 'OpenRouter',
            self::Concentrate => 'Concentrate AI',
            self::Custom      => 'Custom (OpenAI-compatible)',
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $provider): array => [
            'title' => $provider->label(),
            'value' => $provider->value,
        ], self::cases());
    }

    /**
     * Fetch available models from the provider API.
     *
     * @return list<string>
     */
    public function fetchModels(?string $apiKey, ?string $apiUrl = null, ?Client $client = null): array
    {
        return array_map(strval(...), array_keys($this->fetchModelCatalog($apiKey, $apiUrl, $client)));
    }

    /**
     * Fetch available models keyed by id, each with the release timestamp the
     * provider reports (null when it reports none), sorted by id.
     *
     * @return array<string, int|null>
     */
    public function fetchModelCatalog(?string $apiKey, ?string $apiUrl = null, ?Client $client = null): array
    {
        $client ??= new Client(['timeout' => 15, 'allow_redirects' => false]);

        try {
            return match ($this) {
                self::OpenAI                                                                              => $this->fetchOpenAiModels($client, $apiKey, $apiUrl),
                self::Anthropic                                                                           => $this->fetchAnthropicModels($client, $apiKey, $apiUrl),
                self::Gemini                                                                              => $this->fetchGeminiModels($client, $apiKey, $apiUrl),
                self::Ollama                                                                              => $this->fetchOllamaModels($client, $apiUrl),
                self::Azure                                                                               => $this->fetchAzureModels($client, $apiKey, $apiUrl),
                self::Custom                                                                              => $this->discoverModels($apiKey, $apiUrl, $client)['released'],
                self::Groq, self::XAI, self::Mistral, self::DeepSeek, self::OpenRouter, self::Concentrate => $this->fetchOpenAiCompatModels(
                    $client,
                    $apiKey,
                    $this->modelsUrl($apiUrl),
                    harden: (bool) $apiUrl,
                ),
            };
        } catch (TransferException $e) {
            report($e);

            throw new \RuntimeException($this->describeFetchFailure($e), previous: $e);
        } catch (\Exception $e) {
            report($e);

            throw $e;
        }
    }

    /**
     * The model-listing endpoint for this provider: the platform's own base URL
     * when one is configured — a proxy or regional endpoint must be discovered
     * against the same host generation will use — otherwise the provider default.
     */
    private function modelsUrl(?string $apiUrl): string
    {
        return rtrim($apiUrl ?: $this->defaultUrl(), '/').'/models';
    }

    /**
     * Fetch the models of an OpenAI-compatible endpoint along with the base URL
     * that answered, which the caller stores so generation targets the same base.
     *
     * @return array{models: list<string>, released: array<string, int|null>, api_url: string}
     */
    public function discoverModels(?string $apiKey, ?string $apiUrl = null, ?Client $client = null): array
    {
        $client ??= new Client(['timeout' => 15, 'allow_redirects' => false]);

        if ($this !== self::Custom) {
            return $this->discovery($this->fetchModelCatalog($apiKey, $apiUrl, $client), (string) $apiUrl);
        }

        if (! $apiUrl) {
            return $this->discovery([], '');
        }

        $failure = null;

        foreach ($this->customBaseUrls($apiUrl) as $base) {
            try {
                return $this->discovery($this->fetchOpenAiCompatModels($client, $apiKey, $base.'/models', harden: true), $base);
            } catch (TransferException $e) {
                report($e);

                $failure ??= new \RuntimeException($this->describeFetchFailure($e), previous: $e);
            }
        }

        throw $failure ?? new \RuntimeException(trans('admin::app.configuration.platform.message.fetch-models-fail'));
    }

    /**
     * @param  array<string, int|null>  $catalog
     * @return array{models: list<string>, released: array<string, int|null>, api_url: string}
     */
    private function discovery(array $catalog, string $apiUrl): array
    {
        return [
            'models'   => array_map(strval(...), array_keys($catalog)),
            'released' => $catalog,
            'api_url'  => $apiUrl,
        ];
    }

    /**
     * Index a provider's model listing by id with its release timestamp, which
     * providers report as a unix time (created) or an ISO date (created_at).
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @return array<string, int|null>
     */
    private function catalog(iterable $rows, string $idKey, ?string $releasedKey, ?\Closure $normalizeId = null): array
    {
        $catalog = [];

        foreach ($rows as $row) {
            if (($row['deprecated'] ?? false) === true
                || ($row['active'] ?? true) === false
                || in_array(strtolower((string) ($row['status'] ?? '')), ['deprecated', 'retired', 'disabled', 'inactive'], true)
                || $this->isDeprecated($row['deprecation'] ?? null)) {
                continue;
            }

            $id = (string) ($row[$idKey] ?? '');
            $id = $normalizeId instanceof \Closure ? $normalizeId($id) : $id;

            if ($id === '') {
                continue;
            }

            $released = $releasedKey === null ? null : ($row[$releasedKey] ?? null);

            $catalog[$id] = match (true) {
                is_int($released)                        => $released,
                is_string($released) && $released !== '' => strtotime($released) ?: null,
                default                                  => null,
            };
        }

        ksort($catalog, SORT_STRING);

        return $catalog;
    }

    private function isDeprecated(mixed $deprecation): bool
    {
        if ($this !== self::Azure || ! is_array($deprecation)) {
            return ! empty($deprecation);
        }

        // Azure reports separate Unix end dates for inference and fine-tuning.
        $inference = $deprecation['inference'] ?? null;

        return is_numeric($inference) && $inference <= now()->timestamp;
    }

    /**
     * OpenAI-compatible bases almost always carry a version segment; a base typed
     * without one still discovers models, so try the versioned path as a fallback.
     *
     * @return list<string>
     */
    private function customBaseUrls(string $apiUrl): array
    {
        $base = rtrim($apiUrl, '/');
        $path = (string) parse_url($base, PHP_URL_PATH);

        if (preg_match('#/v\d+[a-z0-9]*$#i', $path)) {
            return [$base];
        }

        return [$base, $base.'/v1'];
    }

    /**
     * Turn a transport failure into a short message naming only the host and the
     * HTTP status. The upstream body is never shown: the URL may point at a host
     * the caller cannot reach otherwise, and a provider can echo the request back.
     */
    private function describeFetchFailure(TransferException $e): string
    {
        $host = $e instanceof RequestException || $e instanceof ConnectException
            ? $e->getRequest()->getUri()->getHost()
            : '';
        $response = $e instanceof RequestException ? $e->getResponse() : null;

        if (! $response instanceof ResponseInterface) {
            return trans('admin::app.configuration.platform.message.fetch-models-unreachable', ['host' => $host]);
        }

        return trans('admin::app.configuration.platform.message.fetch-models-http-error', [
            'status' => $response->getStatusCode(),
            'host'   => $host,
        ]);
    }

    private function fetchOpenAiModels(Client $client, ?string $apiKey, ?string $apiUrl = null): array
    {
        $url = $this->modelsUrl($apiUrl);

        $response = $client->get($url, $this->discoveryOptions($url, $apiUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$apiKey,
                'Content-Type'  => 'application/json',
            ],
        ]));

        $data = json_decode($response->getBody()->getContents(), true);

        return $this->catalog($data['data'] ?? [], 'id', 'created');
    }

    private function fetchGeminiModels(Client $client, ?string $apiKey, ?string $apiUrl = null): array
    {
        $url = $this->modelsUrl($apiUrl);

        $response = $client->get($url, $this->discoveryOptions($url, $apiUrl, [
            'headers' => ['x-goog-api-key' => (string) $apiKey],
        ]));

        $data = json_decode($response->getBody()->getContents(), true);

        $generative = array_filter(
            $data['models'] ?? [],
            static fn (array $model): bool => ! isset($model['supportedGenerationMethods'])
                || array_intersect(['generateContent', 'predict'], $model['supportedGenerationMethods']) !== [],
        );

        return $this->catalog($generative, 'name', null, static fn (string $name): string => str_replace('models/', '', $name));
    }

    /**
     * Discovery options for a provider whose base url the platform may override.
     * A platform-supplied host is pinned and barred from redirecting, so a
     * validated url cannot pivot to an internal one between check and fetch.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function discoveryOptions(string $url, ?string $apiUrl, array $options): array
    {
        return $apiUrl ? $this->ssrfGuardedOptions($url, $options) : $options;
    }

    private function fetchOpenAiCompatModels(Client $client, ?string $apiKey, string $url, bool $harden = false): array
    {
        $options = [
            'headers' => [
                'Authorization' => 'Bearer '.$apiKey,
                'Content-Type'  => 'application/json',
            ],
        ];

        $response = $client->get($url, $harden ? $this->ssrfGuardedOptions($url, $options) : $options);

        $data = json_decode($response->getBody()->getContents(), true);

        return $this->catalog($data['data'] ?? [], 'id', 'created', static fn (string $id): string => ltrim($id, '~'));
    }

    /**
     * List Ollama models. The local daemon default is called unpinned, with
     * redirects off: it is the one host a platform may reach without validation.
     */
    private function fetchOllamaModels(Client $client, ?string $apiUrl): array
    {
        $url = rtrim($apiUrl ?: $this->defaultUrl(), '/').'/api/tags';

        $options = $this->isLocalOllamaDefault($apiUrl)
            ? ['allow_redirects' => false]
            : $this->ssrfGuardedOptions($url);

        $response = $client->get($url, $options);

        $data = json_decode($response->getBody()->getContents(), true);

        return $this->catalog($data['models'] ?? [], 'name', 'modified_at');
    }

    /**
     * Forbid redirect following and pin the host to the address validation
     * resolved, so a user-supplied model-discovery URL cannot pivot to an
     * internal host via a 30x redirect or DNS rebinding. A URL that cannot be
     * validated and pinned is refused rather than fetched.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     *
     * @throws \RuntimeException
     */
    private function ssrfGuardedOptions(string $url, array $options = []): array
    {
        $pinned = SafeWebhookUrl::pinnedHttpOptions($url);

        if ($pinned === null) {
            throw new \RuntimeException(trans('admin::app.configuration.platform.message.unsafe-api-url'));
        }

        return array_merge($options, $pinned);
    }

    private function fetchAnthropicModels(Client $client, ?string $apiKey, ?string $apiUrl = null): array
    {
        $url = $this->modelsUrl($apiUrl);

        $response = $client->get($url, $this->discoveryOptions($url, $apiUrl, [
            'headers' => [
                'x-api-key'         => $apiKey,
                'anthropic-version' => '2023-06-01',
                'Content-Type'      => 'application/json',
            ],
        ]));

        $data = json_decode($response->getBody()->getContents(), true);

        return $this->catalog($data['data'] ?? [], 'id', 'created_at');
    }

    private function fetchAzureModels(Client $client, ?string $apiKey, ?string $apiUrl): array
    {
        if (! $apiUrl) {
            return [];
        }

        $base = rtrim($apiUrl, '/');

        $failure = null;

        foreach (["{$base}/openai/v1/models?api-version=preview", "{$base}/openai/models?api-version=2024-10-21"] as $url) {
            try {
                $response = $client->get($url, $this->ssrfGuardedOptions($url, [
                    'headers' => [
                        'api-key'      => $apiKey,
                        'Content-Type' => 'application/json',
                    ],
                ]));

                $data = json_decode($response->getBody()->getContents(), true);

                return $this->catalog($data['data'] ?? [], 'id', 'created_at');
            } catch (RequestException $e) {
                report($e);

                $failure ??= $e;
            }
        }

        throw $failure;
    }
}
