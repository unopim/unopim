<?php

namespace Webkul\AiAgent\Chat\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Concerns\ChecksPermission;
use Webkul\AiAgent\Chat\Contracts\PimTool;
use Webkul\AiAgent\DTOs\CredentialConfig;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Services\EnrichmentService;
use Webkul\MagicAI\Enums\AiProvider;
use Webkul\Product\Repositories\ProductRepository;

class GenerateContent implements PimTool
{
    public function __construct(
        protected EnrichmentService $enrichmentService,
        protected ProductRepository $productRepository,
    ) {}

    public function register(ChatContext $context): Tool
    {
        return new class($context, $this->enrichmentService, $this->productRepository) extends ContextualTool
        {
            use ChecksPermission;

            public function __construct(
                ChatContext $context,
                protected EnrichmentService $enrichmentService,
                protected ProductRepository $productRepository,
            ) {
                parent::__construct($context);
            }

            public function name(): string
            {
                return 'generate_content';
            }

            public function description(): string
            {
                return 'Generate product name, description, and SEO content for a product.';
            }

            public function schema(JsonSchema $schema): array
            {
                return [
                    'sku'         => $schema->string()->description('Product SKU to generate content for'),
                    'instruction' => $schema->string()->description('Optional instructions for content generation style or focus'),
                ];
            }

            public function handle(Request $request): string
            {
                if ($denied = $this->denyUnlessAllowed($this->context, 'catalog.products.edit')) {
                    return $denied;
                }

                $sku = $request->string('sku')->toString();
                $instruction = $request->string('instruction')->toString() ?: null;

                $product = $this->productRepository->findRowBySku($sku);

                if (! $product) {
                    return json_encode(['error' => "Product not found: {$sku}"]);
                }

                [$ctx, $options] = $this->enrichmentService->productContext(
                    json_decode((string) $product->values, true) ?? [],
                    $this->context->channel,
                    $this->context->locale,
                    $instruction ?? '',
                );

                try {
                    // Configure API client with the platform from this chat session
                    $apiClient = resolve(AiApiClient::class);
                    $apiClient->configure(new CredentialConfig(
                        id: $this->context->platform->id,
                        label: $this->context->platform->label,
                        provider: $this->context->platform->provider,
                        apiUrl: $this->context->platform->api_url ?: AiProvider::from($this->context->platform->provider)->defaultUrl(),
                        apiKey: $this->context->platform->api_key,
                        model: $this->context->model,
                    ));

                    $enriched = $this->enrichmentService->enrich(
                        ctx: $ctx,
                        credentialId: 0,
                        apiClient: $apiClient,
                        options: $options,
                    );

                    $generated = $enriched->enrichment;

                    if ($generated === []) {
                        return json_encode(['info' => 'All content fields are already filled.']);
                    }

                    // Auto-apply the generated content to the product
                    $productValues = json_decode((string) $product->values, true) ?? [];

                    foreach ($generated as $key => $value) {
                        $productValues['channel_locale_specific'][$this->context->channel][$this->context->locale][$key] = $value;
                    }

                    $this->productRepository->updateWithValues(['values' => $productValues], $product->id);

                    return json_encode([
                        'result' => [
                            'generated' => array_keys($generated),
                            'sku'       => $product->sku,
                            'content'   => $generated,
                        ],
                        'product_url' => route('admin.catalog.products.edit', $product->id),
                    ]);
                } catch (\Throwable $e) {
                    return json_encode(['error' => 'Content generation failed: '.$e->getMessage()]);
                }
            }
        };
    }
}
