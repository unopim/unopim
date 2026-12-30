<?php

namespace Webkul\AiAgent\Services;

use Webkul\AiAgent\DTOs\CredentialConfig;
use Webkul\AiAgent\DTOs\ImageProductContext;
use Webkul\AiAgent\Exceptions\ApiException;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Repositories\CredentialRepository;

/**
 * Enriches an ImageProductContext by generating missing product attributes
 * (name, description, SEO fields, etc.) via a second AI call.
 */
class EnrichmentService
{
    /**
     * Keys to generate if absent in the context.
     *
     * @var array<string>
     */
    protected const TARGETS = [
        'name',
        'short_description',
        'description',
        'meta_title',
        'meta_description',
        'meta_keywords',
    ];

    /**
     * Output budget (maxTokens) of a single enrichment call.
     */
    public const int MAX_OUTPUT_TOKENS = 2048;

    /**
     * Token usage reported by the last enrich() call.
     *
     * @var array{tokensUsed: int, cachedTokens: int}
     */
    protected array $lastUsage = ['tokensUsed' => 0, 'cachedTokens' => 0];

    public function __construct(
        protected AiApiClient $apiClient,
        protected CredentialRepository $credentialRepository,
    ) {}

    /**
     * Enrich the ImageProductContext with AI-generated attributes.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws ApiException
     */
    public function enrich(ImageProductContext $ctx, int $credentialId = 0, ?AiApiClient $apiClient = null, array $options = []): ImageProductContext
    {
        $messages = $this->previewMessages($ctx, $options);

        if ($messages === []) {
            return $ctx;
        }

        // Use pre-configured client if provided
        if ($apiClient instanceof AiApiClient) {
            $this->apiClient = $apiClient;
        } elseif ($credentialId > 0) {
            $credential = $this->credentialRepository->findOrFail($credentialId);
            $config = CredentialConfig::fromModel($credential);
            $this->apiClient->configure($config);
        } else {
            $config = $this->buildMagicAiConfig();
            $this->apiClient->configure($config);
        }

        $response = $this->apiClient->chat(messages: $messages, maxTokens: self::MAX_OUTPUT_TOKENS, temperature: 0.6);

        $this->lastUsage = [
            'tokensUsed'   => (int) ($response['tokensUsed'] ?? 0),
            'cachedTokens' => (int) ($response['cachedTokens'] ?? 0),
        ];

        $generated = array_intersect_key(
            array_filter($this->parseResponse($response['content'] ?? ''), fn (mixed $value): bool => is_string($value) && trim($value) !== ''),
            array_flip($this->missingTargets($ctx, $options)),
        );

        // Score: AI-generated fields get medium confidence
        $confidence = [];
        foreach ($generated as $key => $value) {
            $confidence[$key] = 0.65;
        }

        // Vision-detected attributes get high confidence
        foreach ($ctx->attributes as $key => $value) {
            if (! empty($value)) {
                $confidence[$key] = 0.90;
            }
        }

        return $ctx
            ->withEnrichment($generated)
            ->withConfidence($confidence);
    }

    /**
     * Build the messages an enrichment call would send, without calling the provider.
     * Returns an empty array when every target attribute is already filled.
     *
     * Options: `locale`, `instruction`, `common` (reference values), `targets`
     * (attribute codes to fill instead of the default content fields) and
     * `hints` (a short description per target code, such as its label).
     *
     * Completeness is checked against the locale-specific attributes only; the
     * product-level `common` values are passed as reference so content present
     * in another locale does not suppress generation here.
     *
     * @param  array<string, mixed>  $options
     * @return array<int, array{role: string, content: string}>
     */
    public function previewMessages(ImageProductContext $ctx, array $options = []): array
    {
        $missing = $this->missingTargets($ctx, $options);

        if ($missing === []) {
            return [];
        }

        return $this->buildMessages(
            array_merge($ctx->enrichment, $ctx->attributes),
            $missing,
            $options['locale'] ?? 'en',
            $options['instruction'] ?? '',
            $ctx,
            $options['common'] ?? [],
            is_array($options['hints'] ?? null) ? $options['hints'] : [],
        );
    }

    /**
     * The content fields filled when the caller names no targets.
     *
     * @return list<string>
     */
    public static function defaultTargets(): array
    {
        return self::TARGETS;
    }

    /**
     * Token usage reported by the last enrich() call.
     *
     * @return array{tokensUsed: int, cachedTokens: int}
     */
    public function lastUsage(): array
    {
        return $this->lastUsage;
    }

    /**
     * The target keys still empty in the context: the caller's `targets` option,
     * or the default content fields.
     *
     * @param  array<string, mixed>  $options
     * @return list<string>
     */
    protected function missingTargets(ImageProductContext $ctx, array $options): array
    {
        $existing = array_merge($ctx->enrichment, $ctx->attributes);

        $targets = isset($options['targets']) && is_array($options['targets']) ? $options['targets'] : self::TARGETS;

        return array_values(array_filter(
            $targets,
            fn (mixed $key): bool => is_string($key) && empty($existing[$key]),
        ));
    }

    /**
     * Build the enrichment context and options for a stored product's values,
     * scoped to one channel and locale.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ImageProductContext, 1: array<string, mixed>}
     */
    public function productContext(array $values, string $channel, string $locale, string $instruction = ''): array
    {
        $common = $values['common'] ?? [];

        $ctx = new ImageProductContext(
            detectedProduct: $common['product_type'] ?? null,
            attributes: $values['channel_locale_specific'][$channel][$locale] ?? [],
            category: $values['categories'][0] ?? null,
        );

        return [$ctx, [
            'locale'      => $locale,
            'instruction' => $instruction,
            'common'      => $common,
        ]];
    }

    /**
     * Build the AI messages for enrichment.
     *
     * @param  array<string, mixed>  $existing
     * @param  array<string>  $missing
     * @param  array<string, string>  $hints
     * @return array<int, array{role: string, content: string}>
     */
    protected function buildMessages(
        array $existing,
        array $missing,
        string $locale,
        string $instruction,
        ImageProductContext $ctx,
        array $common = [],
        array $hints = [],
    ): array {
        // Merge common (product-level) data with locale-specific data so the AI
        // has full product context (e.g. English copy to translate from) while
        // the completeness check that determined $missing used locale-only data.
        $contextData = $common === [] ? $existing : array_merge($common, $existing);
        $existingJson = json_encode($contextData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $targetKeys = json_encode($missing);

        $hintLines = '';
        foreach (array_intersect_key($hints, array_flip($missing)) as $code => $hint) {
            $hintLines .= "\n- {$code}: {$hint}";
        }

        if ($hintLines !== '') {
            $hintLines = "\nWhat each key holds:{$hintLines}";
        }

        $extra = '';
        if ($instruction !== '' && $instruction !== '0') {
            $extra = "\n\nAdditional instructions from the user:\n{$instruction}";
        }

        $productInfo = '';
        if ($ctx->detectedProduct) {
            $productInfo = "\nDetected product type: {$ctx->detectedProduct}";
        }
        if ($ctx->category) {
            $productInfo .= "\nSuggested category: {$ctx->category}";
        }

        return [
            [
                'role'    => 'system',
                'content' => <<<SYSTEM
                    You are a professional product content writer for an e-commerce PIM.
                    Generate only the requested attributes for the product catalog.
                    Base your response on the provided product data.
                    Target locale: {$locale}.
                    Return a single flat JSON object with exactly the requested keys.
                    Use concise, conversion-focused copy.
                    SYSTEM,
            ],
            [
                'role'    => 'user',
                'content' => <<<USER
                    Existing product data:
                    {$existingJson}
                    {$productInfo}
                    {$extra}

                    Generate values for these missing attributes: $targetKeys
                    $hintLines

                    Return ONLY a JSON object with those keys and no other text.
                    USER,
            ],
        ];
    }

    /**
     * Parse JSON from AI response.
     *
     * @return array<string, mixed>
     */
    protected function parseResponse(string $raw): array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $raw);
        $clean = preg_replace('/\s*```\s*$/m', '', $clean ?? $raw);
        $decoded = json_decode(trim($clean ?? ''), true);

        return (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [];
    }

    /**
     * Build a CredentialConfig from the Magic AI system configuration.
     * Used when credentialId = 0 (no custom credential specified).
     */
    protected function buildMagicAiConfig(): CredentialConfig
    {
        $platform = (string) (core()->getConfigData('general.magic_ai.settings.ai_platform') ?? 'openai');
        $apiKey = (string) (core()->getConfigData('general.magic_ai.settings.api_key') ?? '');
        $models = (string) (core()->getConfigData('general.magic_ai.settings.api_model') ?? 'gpt-4o');
        $domain = (string) (core()->getConfigData('general.magic_ai.settings.api_domain') ?? '');
        $model = trim(explode(',', $models)[0]);

        if ($domain === '' || $domain === '0') {
            $domain = match ($platform) {
                'openai' => 'https://api.openai.com/v1',
                'gemini' => 'https://generativelanguage.googleapis.com',
                'groq'   => 'https://api.groq.com',
                'ollama' => 'http://localhost:11434',
                default  => 'https://api.openai.com/v1',
            };
        } elseif (! preg_match('#^https?://#i', $domain)) {
            $domain = 'https://'.$domain;
        }

        return new CredentialConfig(
            id: 0,
            label: 'Magic AI',
            provider: $platform,
            apiUrl: $domain,
            apiKey: $apiKey,
            model: $model,
        );
    }
}
