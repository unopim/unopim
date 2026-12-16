<?php

namespace Webkul\AiAgent\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pre-flight token estimate for bulk AI content generation over a product selection.
 *
 * Builds the exact messages EnrichmentService would send for a bounded sample
 * of the selection and extrapolates to the full count, so a huge selection is
 * never loaded into memory.
 *
 * @phpstan-type TokenEstimate array{products: int, sampled: int, sampled_estimate: bool, estimated_input_tokens: int, max_output_tokens: int, confirm?: bool, channel?: string, locale?: string}
 */
class BulkEnrichmentEstimator
{
    /**
     * Products whose prompts are built to derive the estimate.
     */
    public const int SAMPLE_SIZE = 20;

    /**
     * Default size above which a selection gets the estimate on the confirmation step.
     */
    public const int BULK_THRESHOLD = 10;

    /**
     * Largest threshold the settings form accepts.
     */
    public const int MAX_THRESHOLD = 1000;

    /**
     * Configuration key of the switch that turns the bulk estimate on or off.
     */
    public const string ENABLED_CONFIG = 'general.magic_ai.agentic_pim.bulk_estimate_enabled';

    /**
     * Configuration key of the selection size above which the estimate is shown.
     */
    public const string THRESHOLD_CONFIG = 'general.magic_ai.agentic_pim.bulk_estimate_threshold';

    /**
     * Create a new estimator instance.
     */
    public function __construct(
        protected EnrichmentService $enrichmentService,
        protected TokenEstimator $tokenEstimator,
    ) {}

    /**
     * Determine whether the bulk token estimate is turned on in the configuration.
     */
    public static function enabled(): bool
    {
        return (bool) (core()->getConfigData(self::ENABLED_CONFIG) ?? true);
    }

    /**
     * Get the configured selection size above which the estimate is shown.
     *
     * The stored value is clamped to the settings range, since the configuration
     * save does not enforce the field's validation rules on the server.
     */
    public static function threshold(): int
    {
        return min(max((int) core()->getConfigData(self::THRESHOLD_CONFIG) ?: self::BULK_THRESHOLD, 1), self::MAX_THRESHOLD);
    }

    /**
     * Estimate the tokens one content generation call per product would use.
     *
     * The query must select the product `values` column.
     *
     * @return TokenEstimate
     */
    public function estimate(Builder $query, int $limit, string $channel, string $locale, string $instruction = ''): array
    {
        $products = DB::query()->fromSub((clone $query)->select('id')->limit($limit), 'selection')->count();

        $sample = $this->sample($query, $limit, $products);

        $sampleInput = 0;
        $sampleCalls = 0;

        foreach ($sample as $row) {
            [$ctx, $options] = $this->enrichmentService->productContext(
                json_decode((string) $row->values, true) ?: [],
                $channel,
                $locale,
                $instruction,
            );

            $messages = $this->enrichmentService->previewMessages($ctx, $options);

            if ($messages === []) {
                continue;
            }

            $sampleCalls++;
            $sampleInput += $this->tokenEstimator->estimateMessages($messages);
        }

        $sampled = $sample->count();
        $scale = $sampled > 0 ? $products / $sampled : 0;

        $estimate = [
            'products'               => $products,
            'sampled'                => $sampled,
            'sampled_estimate'       => $sampled < $products,
            'estimated_input_tokens' => (int) ceil($sampleInput * $scale),
            'max_output_tokens'      => (int) ceil($sampleCalls * $scale) * EnrichmentService::MAX_OUTPUT_TOKENS,
        ];

        Log::info('AI Agent bulk enrichment token estimate', $estimate + [
            'channel' => $channel,
            'locale'  => $locale,
        ]);

        return $estimate;
    }

    /**
     * Fetch the sampled rows, spread evenly across the selection so the extrapolation is not biased towards the lowest ids.
     *
     * @return Collection<int, object>
     */
    protected function sample(Builder $query, int $limit, int $products): Collection
    {
        if ($products <= self::SAMPLE_SIZE) {
            return (clone $query)->limit($limit)->get();
        }

        $ids = (clone $query)->select('id')->limit($limit)->pluck('id');

        $picked = collect(range(0, self::SAMPLE_SIZE - 1))
            ->map(fn (int $position): mixed => $ids->get((int) floor($position * $ids->count() / self::SAMPLE_SIZE)))
            ->filter()
            ->all();

        return (clone $query)->whereIn('id', $picked)->get();
    }

    /**
     * Return the estimate when it has exactly the expected shape, null otherwise.
     *
     * @return TokenEstimate|null
     */
    public static function normalize(mixed $estimate): ?array
    {
        if (! is_array($estimate) || ! is_bool($estimate['sampled_estimate'] ?? null)) {
            return null;
        }

        $normalized = ['sampled_estimate' => $estimate['sampled_estimate']];

        foreach (['products', 'sampled', 'estimated_input_tokens', 'max_output_tokens'] as $key) {
            $value = $estimate[$key] ?? null;

            if (! is_int($value) || $value < 0) {
                return null;
            }

            $normalized[$key] = $value;
        }

        foreach (['channel', 'locale'] as $key) {
            $value = $estimate[$key] ?? null;

            if ($value === null) {
                continue;
            }

            if (! is_string($value) || ! preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $value)) {
                return null;
            }

            $normalized[$key] = $value;
        }

        if (isset($estimate['confirm'])) {
            if (! is_bool($estimate['confirm'])) {
                return null;
            }

            $normalized['confirm'] = $estimate['confirm'];
        }

        return array_filter([
            'products'               => $normalized['products'],
            'sampled'                => $normalized['sampled'],
            'sampled_estimate'       => $normalized['sampled_estimate'],
            'estimated_input_tokens' => $normalized['estimated_input_tokens'],
            'max_output_tokens'      => $normalized['max_output_tokens'],
            'confirm'                => $normalized['confirm'] ?? null,
            'channel'                => $normalized['channel'] ?? null,
            'locale'                 => $normalized['locale'] ?? null,
        ], fn (int|bool|string|null $value): bool => $value !== null);
    }
}
