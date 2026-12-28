<?php

namespace Webkul\AiAgent\Chat\Tools;

use Laravel\Ai\Contracts\Tool;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Concerns\ChecksPermission;
use Webkul\AiAgent\Chat\Contracts\PimTool;
use Webkul\Product\Repositories\ProductRepository;

abstract class ProductTool implements PimTool, Tool
{
    use ChecksPermission;

    protected ChatContext $context;

    public function __construct(protected ProductRepository $productRepository) {}

    /**
     * Each registered tool keeps the context of the chat that registered it.
     */
    final public function register(ChatContext $context): Tool
    {
        $tool = clone $this;
        $tool->context = $context;

        return $tool;
    }

    /**
     * Split text into lowercase words.
     *
     * @return array<int, string>
     */
    protected function words(string $text, int $limit = -1): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), $limit, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Existing SKUs closest to a mistyped one, sharing its leading segment.
     *
     * @return array<int, string>
     */
    protected function closestSkus(string $sku): array
    {
        $needle = mb_strtolower($sku);
        $prefix = $this->words($needle, 2)[0] ?? '';

        if ($prefix === '') {
            return [];
        }

        $maxDistance = max(3, intdiv(strlen($needle), 3));

        return $this->productRepository->skusStartingWith($prefix, 500)
            ->map(fn (string $candidate): array => [$candidate, levenshtein($needle, mb_strtolower($candidate))])
            ->filter(fn (array $pair): bool => $pair[1] <= $maxDistance)
            ->sortBy(fn (array $pair): int => $pair[1])
            ->take(5)
            ->map(fn (array $pair): string => $pair[0])
            ->values()
            ->all();
    }
}
