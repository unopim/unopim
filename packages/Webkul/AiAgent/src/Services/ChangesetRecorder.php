<?php

namespace Webkul\AiAgent\Services;

use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\GovernedWriteTool;
use Webkul\AiAgent\Models\Changeset;
use Webkul\AiAgent\Repositories\ChangesetRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Records every write the chat agent applies, with the previous values of the
 * products it targeted by SKU, so the change can be audited and rolled back.
 */
class ChangesetRecorder
{
    /**
     * Above this many targeted products no snapshot is kept and the changeset is audit-only.
     */
    public const MAX_SNAPSHOT_PRODUCTS = 100;

    /**
     * Create the changeset recorder.
     */
    public function __construct(
        protected ChangesetRepository $changesetRepository,
        protected ProductRepository $productRepository,
    ) {}

    /**
     * Capture the current values of the products a tool call targets by `sku` or `skus`.
     *
     * Returns null when the call names more products than can be snapshotted.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<array{product_id: int, sku: string, previous_values: array<string, mixed>}>|null
     */
    public function snapshot(array $arguments): ?array
    {
        $skus = $this->targetedSkus($arguments);

        if ($skus === []) {
            return [];
        }

        if (count($skus) > self::MAX_SNAPSHOT_PRODUCTS) {
            return null;
        }

        return $this->productRepository->getModel()->newQuery()
            ->whereIn('sku', $skus)
            ->orderBy('id')
            ->get(['id', 'sku', 'values'])
            ->map(fn (Product $product): array => [
                'product_id'      => (int) $product->id,
                'sku'             => (string) $product->sku,
                'previous_values' => (array) $product->values,
            ])
            ->all();
    }

    /**
     * Store an applied changeset for one executed write tool call.
     *
     * @param  array<string, mixed>  $arguments
     * @param  list<array{product_id: int, sku: string, previous_values: array<string, mixed>}>|null  $snapshot
     */
    public function record(ChatContext $context, string $tool, array $arguments, ?array $snapshot, ?string $proposalId = null, ?int $affectedCount = null): Changeset
    {
        $products = $snapshot ?? [];
        $affectedCount ??= count($products);

        if ($products !== []) {
            $current = $this->productRepository->getModel()->newQuery()
                ->whereKey(array_column($products, 'product_id'))
                ->get(['id', 'values'])->keyBy('id');

            foreach ($products as $index => $product) {
                $saved = $current->get($product['product_id']);
                if ($saved !== null) {
                    $products[$index]['applied_values'] = (array) $saved->values;
                }
            }
        }

        return $this->changesetRepository->create([
            'user_id'         => $context->user?->id,
            'source'          => Changeset::SOURCE_CHAT,
            'tool'            => $tool,
            'conversation_id' => $context->conversationId,
            'proposal_id'     => $proposalId,
            'description'     => mb_substr(trans('ai-agent::app.changesets.chat-description', [
                'action' => GovernedWriteTool::label($tool),
                'count'  => $affectedCount,
            ]), 0, 500),
            'changes'         => [
                'arguments'          => $arguments,
                'products'           => $products,
                'snapshot_truncated' => $snapshot === null,
            ],
            'status'          => Changeset::STATUS_APPLIED,
            'affected_count'  => $affectedCount,
            'applied_at'      => now(),
        ]);
    }

    /**
     * Distinct SKUs named by the `sku` (comma-separated allowed) and `skus` arguments.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<string>
     */
    protected function targetedSkus(array $arguments): array
    {
        $skus = [];

        foreach (['sku', 'skus'] as $key) {
            $value = $arguments[$key] ?? null;

            $parts = match (true) {
                is_string($value) => explode(',', $value),
                is_array($value)  => array_filter($value, is_string(...)),
                default           => [],
            };

            foreach ($parts as $sku) {
                $sku = trim($sku);

                if ($sku !== '') {
                    $skus[$sku] = $sku;
                }
            }
        }

        return array_values($skus);
    }
}
