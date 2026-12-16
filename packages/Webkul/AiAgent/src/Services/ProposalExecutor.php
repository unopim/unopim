<?php

namespace Webkul\AiAgent\Services;

use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\GovernedWriteTool;
use Webkul\AiAgent\Chat\ToolPayload;
use Webkul\AiAgent\Chat\ToolRegistry;
use Webkul\AiAgent\Enums\ApprovalMode;
use Webkul\AiAgent\Events\AiChangeApproved;
use Webkul\AiAgent\Events\AiChangeRejected;
use Webkul\AiAgent\Exceptions\ProposalException;
use Webkul\AiAgent\Models\Proposal;
use Webkul\AiAgent\Repositories\ProposalRepository;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Repository\MagicAIPlatformRepository;
use Webkul\User\Models\Admin;

/**
 * Runs a proposal the admin approved, once, with the admin's current permissions.
 */
class ProposalExecutor
{
    /**
     * Create the proposal executor.
     */
    public function __construct(
        protected ProposalRepository $proposalRepository,
        protected ToolRegistry $toolRegistry,
        protected MagicAIPlatformRepository $platformRepository,
    ) {}

    /**
     * Apply the proposal and return its decoded tool payload.
     *
     * The tool is rebuilt for the admin through the registry, so a permission,
     * module or tool that is gone since the proposal was made blocks it.
     *
     * @return array{proposal: Proposal, payload: array<string, mixed>|null, mutated: bool}
     *
     * @throws ProposalException
     */
    public function approve(Proposal $proposal, Admin $admin): array
    {
        $this->ensurePending($proposal);

        $tool = $this->resolveTool($proposal, $admin);

        if (! $this->proposalRepository->claim($proposal->id)) {
            throw ProposalException::alreadyDecided();
        }

        try {
            [$raw, $changeset] = $tool->runApproved(new Request($proposal->arguments), $proposal->id);
        } catch (\Throwable $e) {
            report($e);

            $this->proposalRepository->finish($proposal->id, Proposal::STATUS_FAILED, ['error' => trans('ai-agent::app.proposals.failed-generic')], null);

            throw ProposalException::failed();
        }

        $payload = ToolPayload::decode($raw);

        $mutated = ToolPayload::reportsMutation($payload);

        $this->proposalRepository->finish(
            $proposal->id,
            isset($payload['error']) ? Proposal::STATUS_FAILED : Proposal::STATUS_APPLIED,
            $payload,
            $changeset?->id,
        );

        $proposal->refresh();

        event(new AiChangeApproved($proposal, $changeset));

        return ['proposal' => $proposal, 'payload' => $payload, 'mutated' => $mutated];
    }

    /**
     * Reject a pending proposal.
     *
     * @throws ProposalException
     */
    public function reject(Proposal $proposal): Proposal
    {
        $this->ensurePending($proposal);

        if (! $this->proposalRepository->reject($proposal->id)) {
            throw ProposalException::alreadyDecided();
        }

        $proposal->refresh();

        event(new AiChangeRejected($proposal));

        return $proposal;
    }

    /**
     * Refuse a decided or expired proposal; an expired one is marked so.
     *
     * @throws ProposalException
     */
    protected function ensurePending(Proposal $proposal): void
    {
        if ($proposal->status !== Proposal::STATUS_PENDING) {
            throw ProposalException::alreadyDecided();
        }

        if ($proposal->isExpired()) {
            $this->proposalRepository->expire($proposal->id);

            throw ProposalException::expired();
        }
    }

    /**
     * Rebuild the proposed write tool for the admin, or refuse.
     *
     * @throws ProposalException
     */
    protected function resolveTool(Proposal $proposal, Admin $admin): GovernedWriteTool
    {
        $context = $this->context($proposal, $admin);

        foreach ($this->toolRegistry->build($context) as $tool) {
            if ($tool instanceof GovernedWriteTool && $tool->name() === $proposal->tool) {
                return $tool;
            }
        }

        throw ProposalException::forbidden();
    }

    /**
     * Recreate the chat context the proposal was made in, approved so the call runs.
     *
     * @throws ProposalException
     */
    protected function context(Proposal $proposal, Admin $admin): ChatContext
    {
        $saved = $proposal->context;

        $platform = $this->platformRepository->find((int) ($saved['platform_id'] ?? 0));

        if (! $platform instanceof MagicAIPlatform || ! $platform->status) {
            $platform = $this->platformRepository->getActiveDefault();
        }

        if (! $platform instanceof MagicAIPlatform) {
            throw ProposalException::noPlatform();
        }

        $channel = (string) ($saved['channel'] ?? '');
        $locale = (string) ($saved['locale'] ?? '');

        return new ChatContext(
            message: '',
            history: [],
            productId: isset($saved['product_id']) ? (int) $saved['product_id'] : null,
            productSku: $saved['product_sku'] ?? null,
            productName: $saved['product_name'] ?? null,
            locale: core()->isValidScopeCode($locale) ? $locale : core()->getRequestedLocaleCode(),
            channel: core()->isValidScopeCode($channel) ? $channel : core()->getRequestedChannelCode(),
            platform: $platform,
            model: (string) ($saved['model'] ?? ''),
            user: $admin,
            conversationId: $proposal->conversation_id,
            approval: ApprovalMode::Auto,
        );
    }
}
