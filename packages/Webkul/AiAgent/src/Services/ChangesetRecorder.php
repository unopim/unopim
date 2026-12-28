<?php

namespace Webkul\AiAgent\Services;

use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\GovernedWriteTool;
use Webkul\AiAgent\Models\Changeset;
use Webkul\AiAgent\Repositories\ChangesetRepository;
use Webkul\Product\Models\Product;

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
    ) {}

    private bool $capturing = false;

    private ?array $writes = [];

    /**
     * Collect product writes made by this tool invocation in the current request.
     */
    public function capture(array $arguments, \Closure $operation): array
    {
        $previous = [$this->capturing, $this->writes];
        $this->capturing = true;
        $this->writes = count($this->targetedSkus($arguments)) > self::MAX_SNAPSHOT_PRODUCTS ? null : [];

        try {
            $result = $operation();

            return [$result, $this->writes === null ? null : array_values($this->writes)];
        } finally {
            [$this->capturing, $this->writes] = $previous;
        }
    }

    /**
     * Capture the values saved by the model before its original state is synchronized.
     */
    public function updated(Product $product): void
    {
        if (! $this->capturing || $this->writes === null || ! $product->wasChanged('values')) {
            return;
        }

        $before = (array) $product->getOriginal('values');
        $entry = $this->writes[$product->id] ?? null;

        if (($entry !== null && $entry['applied_values'] !== $before)
            || ($entry === null && count($this->writes) >= self::MAX_SNAPSHOT_PRODUCTS)) {
            $this->writes = null;

            return;
        }

        $this->writes[$product->id] = [
            'product_id'      => (int) $product->id,
            'sku'             => (string) $product->sku,
            'previous_values' => $entry['previous_values'] ?? $before,
            'applied_values'  => (array) $product->values,
        ];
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
