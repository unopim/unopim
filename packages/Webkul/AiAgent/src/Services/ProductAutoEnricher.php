<?php

namespace Webkul\AiAgent\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\AiAgent\DTOs\CredentialConfig;
use Webkul\AiAgent\DTOs\ImageProductContext;
use Webkul\AiAgent\Exceptions\TokenBudgetExceededException;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Models\Changeset;
use Webkul\AiAgent\Repositories\ChangesetRepository;
use Webkul\AiAgent\Support\CustomInstructions;
use Webkul\Attribute\Models\Attribute;
use Webkul\Completeness\Repositories\CompletenessSettingsRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Repository\MagicAIPlatformRepository;
use Webkul\MagicAI\Support\ModelRecommender;
use Webkul\Notification\Events\NotificationEvent;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Services\VariantStructurePlanner;

/**
 * Fills the empty text attributes a new product's family asks for, once, with AI.
 *
 * Targets are the family's completeness attributes for the channel (or the
 * default content fields when the family has no completeness settings) that
 * are still empty and that AI may write: text and textarea attributes that are
 * not unique, not identifiers and not number, email or URL fields. A missing
 * URL key is built from the name in code. Each value is written to the bucket
 * its attribute scope uses, the change is recorded for rollback, and the admin
 * who created the product is notified.
 */
class ProductAutoEnricher
{
    /**
     * Attribute codes that hold identifiers, never generated.
     */
    protected const IDENTIFIER_PATTERN = '/(^|_)(sku|gtin|ean|upc|isbn|mpn|barcode|product_number|identifier)(_|$)/i';

    /**
     * Validation types whose values AI must not invent.
     */
    protected const EXCLUDED_VALIDATIONS = ['number', 'decimal', 'email', 'url', 'regex'];

    protected const URL_KEY = 'url_key';

    /**
     * Create the product auto enricher.
     */
    public function __construct(
        protected EnrichmentService $enrichmentService,
        protected MagicAIPlatformRepository $platformRepository,
        protected ProductRepository $productRepository,
        protected CompletenessSettingsRepository $completenessSettingsRepository,
        protected ChangesetRepository $changesetRepository,
        protected VariantStructurePlanner $variantStructurePlanner,
        protected TokenBudget $tokenBudget,
        protected TokenUsageRecorder $tokenUsageRecorder,
        protected ChannelRepository $channelRepository,
    ) {}

    /**
     * Enrich one product for a channel and locale and notify the admin.
     *
     * @return array{status: string, applied: list<string>, needs: list<string>}
     */
    public function enrich(int $productId, string $channel, string $locale, ?int $userId = null): array
    {
        $product = $this->productRepository->find($productId);

        if (! $product instanceof Product) {
            return $this->result('missing');
        }

        $values = (array) $product->values;

        [$targets, $urlKey, $needs] = $this->targets($product, $values, $channel, $locale);

        if ($targets->isEmpty() && ! $urlKey instanceof Attribute) {
            return $this->result('nothing', [], $needs);
        }

        try {
            $generated = $targets->isEmpty() ? [] : $this->generate($product, $values, $targets, $channel, $locale, $userId);
        } catch (TokenBudgetExceededException) {
            return $this->finish($product, $userId, $this->result('budget', [], $needs));
        } catch (\Throwable $e) {
            report($e);

            return $this->finish($product, $userId, $this->result('failed', [], $needs));
        }

        $result = DB::transaction(function () use ($productId, $channel, $locale, $userId, $generated): array {
            $product = $this->productRepository->getModel()->newQuery()->lockForUpdate()->find($productId);

            if (! $product instanceof Product) {
                return $this->result('missing');
            }

            $values = $previousValues = (array) $product->values;
            [$targets, $urlKey, $needs] = $this->targets($product, $values, $channel, $locale);
            $generated = array_intersect_key($generated, array_flip($targets->pluck('code')->all()));

            foreach ($targets as $attribute) {
                if (isset($generated[$attribute->code])) {
                    $attribute->setProductValue($generated[$attribute->code], $values, $channel, $locale);
                }
            }

            if ($urlKey instanceof Attribute) {
                $name = $targets->firstWhere('code', 'name')?->getValueFromProductValues($values, $channel, $locale)
                    ?? $this->valueOf($product, 'name', $values, $channel, $locale);

                if (is_string($name) && trim($name) !== '') {
                    $candidate = $this->uniqueUrlKey($urlKey, $name, $product, $channel, $locale);

                    if ($candidate !== null) {
                        $urlKey->setProductValue($candidate, $values, $channel, $locale);
                        $generated[self::URL_KEY] = true;
                    } else {
                        $needs[] = $urlKey->name ?: $urlKey->code;
                    }
                }
            }

            $applied = array_keys($generated);

            if ($applied === []) {
                return $this->result('empty', [], $needs);
            }

            $saved = $this->productRepository->updateWithValues(['values' => $values], $product->id);

            $this->record($saved, $previousValues, $applied, $userId);

            return $this->result('applied', $applied, $needs);
        });

        return $result['status'] === 'missing' ? $result : $this->finish($product, $userId, $result);
    }

    /**
     * The attributes AI fills, the URL key attribute to build, and the labels
     * of empty attributes it leaves for the admin.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: Collection<int, Attribute>, 1: ?Attribute, 2: list<string>}
     */
    protected function targets(Product $product, array $values, string $channel, string $locale): array
    {
        $family = $product->attribute_family;

        if (! $family) {
            return [collect(), null, []];
        }

        $attributes = $family->customAttributes()->get();

        $channelId = $this->channelRepository->findOneByField('code', $channel)?->id;

        $requiredIds = $channelId === null ? [] : $this->completenessSettingsRepository
            ->findWhere(['family_id' => $family->id, 'channel_id' => $channelId])
            ->pluck('attribute_id')
            ->all();

        $attributes = $requiredIds === []
            ? $attributes->whereIn('code', [...EnrichmentService::defaultTargets(), self::URL_KEY])
            : $attributes->whereIn('id', $requiredIds);

        $empty = $attributes
            ->filter(fn (Attribute $attribute): bool => ! $product->parent_id || $this->variantStructurePlanner->ownsAttribute($product, $attribute->code))
            ->reject(fn (Attribute $attribute): bool => is_filled_value($attribute->getValueFromProductValues($values, $channel, $locale)))
            ->values();

        $urlKey = $empty->firstWhere('code', self::URL_KEY);

        $targets = $empty->filter(fn (Attribute $attribute): bool => $this->isGeneratable($attribute))->values();

        $needs = $empty
            ->reject(fn (Attribute $attribute): bool => $attribute->code === self::URL_KEY || $this->isGeneratable($attribute))
            ->map(fn (Attribute $attribute): string => (string) ($attribute->name ?: $attribute->code))
            ->values()
            ->all();

        return [$targets, $urlKey, $needs];
    }

    /**
     * Whether AI may write this attribute's value.
     */
    protected function isGeneratable(Attribute $attribute): bool
    {
        return in_array($attribute->type, [Attribute::TEXT_TYPE, Attribute::TEXTAREA_TYPE], true)
            && ! $attribute->is_unique
            && $attribute->code !== self::URL_KEY
            && ! preg_match(self::IDENTIFIER_PATTERN, $attribute->code)
            && ! in_array($attribute->validation, self::EXCLUDED_VALIDATIONS, true);
    }

    /**
     * Ask the platform for the target values, within the daily token budget.
     *
     * @param  array<string, mixed>  $values
     * @param  Collection<int, Attribute>  $targets
     * @return array<string, string>
     *
     * @throws TokenBudgetExceededException
     */
    protected function generate(Product $product, array $values, Collection $targets, string $channel, string $locale, ?int $userId): array
    {
        $platform = $this->platformRepository->getActiveDefault();

        $model = $platform instanceof MagicAIPlatform ? ModelRecommender::pickTextModel($platform->model_list) : null;

        throw_if(! $platform instanceof MagicAIPlatform || $model === null, \RuntimeException::class, 'No active AI platform with a text model is configured.');

        $this->tokenBudget->ensureAvailable($userId);

        $apiClient = resolve(AiApiClient::class);
        $apiClient->configure(CredentialConfig::fromPlatform($platform, $model));

        $reference = [];

        foreach ($product->attribute_family->customAttributes()->get() as $attribute) {
            $value = $attribute->getValueFromProductValues($values, $channel, $locale);

            if (is_scalar($value) && trim((string) $value) !== '') {
                $reference[$attribute->code] = $value;
            }
        }

        $context = new ImageProductContext(
            attributes: [],
            category: $values['categories'][0] ?? null,
        );

        $enriched = $this->enrichmentService->enrich($context, apiClient: $apiClient, options: [
            'locale'      => $locale,
            'instruction' => CustomInstructions::fromConfig(),
            'common'      => $reference,
            'targets'     => $targets->pluck('code')->all(),
            'hints'       => $targets->mapWithKeys(fn (Attribute $attribute): array => [
                $attribute->code => ($attribute->name ?: $attribute->code).($attribute->type === Attribute::TEXT_TYPE ? ' (one line)' : ''),
            ])->all(),
        ]);

        $usage = $this->enrichmentService->lastUsage();

        $this->tokenUsageRecorder->record($userId, $usage['tokensUsed'], $usage['cachedTokens']);

        return array_map(
            trim(...),
            $enriched->enrichment,
        );
    }

    /**
     * A URL key slug from the name that no other product uses in the same scope.
     */
    protected function uniqueUrlKey(Attribute $attribute, string $name, Product $product, string $channel, string $locale): ?string
    {
        $base = Str::slug($name) ?: Str::slug($product->sku);
        $path = 'values->'.$attribute->getJsonPath($channel, $locale);

        $candidates = [$base];

        for ($suffix = 2; $suffix <= 50; $suffix++) {
            $candidates[] = "{$base}-{$suffix}";
        }

        $candidates[] = $base.'-'.Str::slug($product->sku);
        $taken = $this->productRepository->getModel()->newQuery()
            ->whereKeyNot($product->id)
            ->whereIn($path, $candidates)
            ->toBase()
            ->distinct()
            ->get([$path.' as candidate'])
            ->pluck('candidate')
            ->all();

        return array_values(array_diff($candidates, $taken))[0] ?? null;
    }

    /**
     * A product value by attribute code, in the attribute's own scope.
     *
     * @param  array<string, mixed>  $values
     */
    protected function valueOf(Product $product, string $code, array $values, string $channel, string $locale): mixed
    {
        $attribute = $product->attribute_family?->customAttributes()->where('attributes.code', $code)->first();

        return $attribute instanceof Attribute ? $attribute->getValueFromProductValues($values, $channel, $locale) : null;
    }

    /**
     * Record the change with the previous values so it can be rolled back.
     *
     * @param  array<string, mixed>  $previousValues
     * @param  list<string>  $applied
     */
    protected function record(Product $product, array $previousValues, array $applied, ?int $userId): void
    {
        $this->changesetRepository->create([
            'user_id'        => $userId,
            'source'         => Changeset::SOURCE_AUTO_ENRICHMENT,
            'description'    => mb_substr(trans('ai-agent::app.changesets.auto-enrichment', [
                'sku'    => $product->sku,
                'fields' => implode(', ', $applied),
            ]), 0, 500),
            'changes'        => [
                'products' => [[
                    'product_id'      => (int) $product->id,
                    'sku'             => (string) $product->sku,
                    'previous_values' => $previousValues,
                    'applied_values'  => (array) $product->values,
                ]],
                'generated' => $applied,
            ],
            'status'         => Changeset::STATUS_APPLIED,
            'affected_count' => 1,
            'applied_at'     => now(),
        ]);
    }

    /**
     * Notify the admin who created the product, then return the result.
     *
     * @param  array{status: string, applied: list<string>, needs: list<string>}  $result
     * @return array{status: string, applied: list<string>, needs: list<string>}
     */
    protected function finish(Product $product, ?int $userId, array $result): array
    {
        if ($userId === null) {
            return $result;
        }

        $parameters = [
            'sku'    => $product->sku,
            'count'  => count($result['applied']),
            'fields' => implode(', ', $result['needs']),
        ];

        $key = match ($result['status']) {
            'applied' => $result['needs'] === [] ? 'applied' : 'applied-needs',
            'budget'  => 'budget-exhausted',
            'empty'   => 'not-enough-data',
            default   => 'failed',
        };

        event(new NotificationEvent([
            'type'         => 'ai_auto_enrichment',
            'route'        => 'admin.catalog.products.edit',
            'route_params' => ['id' => $product->id],
            'title'        => trans('ai-agent::app.auto-enrichment.title'),
            'description'  => trans("ai-agent::app.auto-enrichment.{$key}", $parameters),
            'user_ids'     => [$userId],
        ]));

        return $result;
    }

    /**
     * Summarize applied fields and outstanding enrichment needs.
     *
     * @param  list<string>  $applied
     * @param  list<string>  $needs
     * @return array{status: string, applied: list<string>, needs: list<string>}
     */
    protected function result(string $status, array $applied = [], array $needs = []): array
    {
        return ['status' => $status, 'applied' => $applied, 'needs' => $needs];
    }
}
