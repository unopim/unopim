<?php

namespace Webkul\AiAgent\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\AiAgent\DTOs\CredentialConfig;
use Webkul\AiAgent\DTOs\ImageProductContext;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Services\EnrichmentService;
use Webkul\MagicAI\Enums\AiProvider;
use Webkul\MagicAI\Repository\MagicAIPlatformRepository;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Automatically enriches a product with AI-generated content
 * when it's created or imported with missing fields.
 *
 * Triggered by the auto-enrichment event listener when enabled.
 */
class AutoEnrichProductJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        protected int $productId,
        protected string $locale = 'en_US',
        protected string $channel = 'default',
    ) {
        $this->queue = 'default';
    }

    public function handle(
        EnrichmentService $enrichmentService,
        MagicAIPlatformRepository $platformRepository,
    ): void {
        // Prevent duplicate enrichment via cache lock
        $lock = Cache::lock("auto-enrich:{$this->productId}", 120);

        if (! $lock->get()) {
            return; // Already being enriched by another job
        }

        try {
            $this->enrich($enrichmentService, $platformRepository);
        } finally {
            $lock->release();
        }
    }

    protected function enrich(
        EnrichmentService $enrichmentService,
        MagicAIPlatformRepository $platformRepository,
    ): void {
        $product = DB::table('products')->where('id', $this->productId)->first();

        if (! $product) {
            return;
        }

        $values = json_decode((string) $product->values, true) ?? [];
        $common = $values['common'] ?? [];
        $cl = $values['channel_locale_specific'][$this->channel][$this->locale] ?? [];

        // Check completeness against the locale-specific bucket only — do not
        // fall back to $common so that en_US content does not suppress generation
        // for fr_FR or de_DE.
        $hasName = ! empty($cl['name'] ?? null);
        $hasDescription = ! empty($cl['description'] ?? null);

        if ($hasName && $hasDescription) {
            return; // Product already has core content for this locale
        }

        // Resolve AI platform
        $platform = $platformRepository->getActiveDefault();

        if (! $platform) {
            Log::warning('AutoEnrichProductJob: No AI platform configured', ['sku' => $product->sku]);

            return;
        }

        try {
            $aiProvider = AiProvider::from($platform->provider);
            $apiClient = resolve(AiApiClient::class);
            $apiClient->configure(new CredentialConfig(
                id: $platform->id,
                label: $platform->label,
                provider: $platform->provider,
                apiUrl: $platform->api_url ?: $aiProvider->defaultUrl(),
                apiKey: $platform->api_key,
                model: $platform->model_list[0] ?? 'gpt-4o',
            ));

            // Pass only the locale-specific bucket as attributes so the completeness
            // check inside EnrichmentService is not fooled by $common data.
            $ctx = new ImageProductContext(
                detectedProduct: $common['product_type'] ?? null,
                attributes: $cl,
                category: $values['categories'][0] ?? null,
            );

            $enriched = $enrichmentService->enrich(
                ctx: $ctx,
                credentialId: 0,
                apiClient: $apiClient,
                options: ['locale' => $this->locale, 'common' => $common],
            );

            $generated = $enriched->enrichment;

            if ($generated === []) {
                return;
            }

            if (! $this->applyGenerated($product, $generated)) {
                return;
            }

            Log::info('AutoEnrichProductJob: Enriched product', ['sku' => $product->sku, 'fields' => array_keys($generated)]);
        } catch (\Throwable $e) {
            Log::error('AutoEnrichProductJob failed', ['sku' => $product->sku, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Write the generated keys onto the product as it is now, so edits saved while the provider responded survive.
     *
     * @param  array<string, mixed>  $generated
     */
    protected function applyGenerated(object $product, array $generated): bool
    {
        return DB::transaction(function () use ($product, $generated): bool {
            $stored = DB::table('products')
                ->where('id', $product->id)
                ->lockForUpdate()
                ->value('values');

            if ($stored === null) {
                return false;
            }

            $values = json_decode((string) $stored, true) ?? [];
            $current = $values['channel_locale_specific'][$this->channel][$this->locale] ?? [];

            foreach ($generated as $key => $value) {
                $values['channel_locale_specific'][$this->channel][$this->locale][$key] = $value;
            }

            resolve(ProductRepository::class)->updateWithValues(['values' => $values], $product->id);

            DB::table('ai_agent_changesets')->insert([
                'user_id'        => null,
                'description'    => "Auto-enriched product {$product->sku}: ".implode(', ', array_keys($generated)),
                'changes'        => json_encode([
                    'product_id'      => $product->id,
                    'sku'             => $product->sku,
                    'generated'       => $generated,
                    'previous_values' => [
                        'channel' => $this->channel,
                        'locale'  => $this->locale,
                        'values'  => array_replace(array_fill_keys(array_keys($generated), null), array_intersect_key($current, $generated)),
                    ],
                ]),
                'status'         => 'applied',
                'affected_count' => 1,
                'applied_at'     => now(),
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);

            return true;
        });
    }
}
