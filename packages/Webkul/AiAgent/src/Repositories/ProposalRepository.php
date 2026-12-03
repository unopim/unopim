<?php

namespace Webkul\AiAgent\Repositories;

use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Models\Proposal;
use Webkul\Core\Eloquent\Repository;

class ProposalRepository extends Repository
{
    /**
     * Specify Model class name.
     */
    public function model(): string
    {
        return Proposal::class;
    }

    /**
     * Hold a write tool call for the admin's approval.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function propose(ChatContext $context, string $tool, array $arguments): Proposal
    {
        return $this->model->newQuery()->create([
            'user_id'         => $context->user?->id,
            'conversation_id' => $context->conversationId,
            'tool'            => $tool,
            'arguments'       => $arguments,
            'context'         => [
                'platform_id'  => $context->platform->id,
                'model'        => $context->model,
                'locale'       => $context->locale,
                'channel'      => $context->channel,
                'product_id'   => $context->productId,
                'product_sku'  => $context->productSku,
                'product_name' => $context->productName,
            ],
            'status'          => Proposal::STATUS_PENDING,
        ]);
    }

    /**
     * Find a proposal owned by the admin.
     */
    public function findForUser(string $id, int $userId): ?Proposal
    {
        return $this->model->newQuery()
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();
    }

    /**
     * Atomically move a pending proposal to applying, so it runs at most once.
     */
    public function claim(string $id): bool
    {
        return $this->transition($id, Proposal::STATUS_APPLYING);
    }

    /**
     * Atomically reject a pending proposal.
     */
    public function reject(string $id): bool
    {
        return $this->transition($id, Proposal::STATUS_REJECTED, ['decided_at' => now()]);
    }

    /**
     * Atomically expire a pending proposal.
     */
    public function expire(string $id): bool
    {
        return $this->transition($id, Proposal::STATUS_EXPIRED, ['decided_at' => now()]);
    }

    /**
     * Record the outcome of a claimed proposal.
     *
     * @param  array<string, mixed>|null  $result
     */
    public function finish(string $id, string $status, ?array $result, ?int $changesetId): void
    {
        $this->model->newQuery()
            ->where('id', $id)
            ->where('status', Proposal::STATUS_APPLYING)
            ->update([
                'status'       => $status,
                'result'       => $result === null ? null : json_encode($result),
                'changeset_id' => $changesetId,
                'decided_at'   => now(),
            ]);
    }

    /**
     * Conditional UPDATE ... WHERE status = 'pending'; true only for the caller that changed the row.
     *
     * @param  array<string, mixed>  $extra
     */
    protected function transition(string $id, string $status, array $extra = []): bool
    {
        return $this->model->newQuery()
            ->where('id', $id)
            ->where('status', Proposal::STATUS_PENDING)
            ->update(['status' => $status] + $extra) === 1;
    }
}
