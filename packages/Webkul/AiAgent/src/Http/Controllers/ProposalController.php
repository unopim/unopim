<?php

namespace Webkul\AiAgent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Webkul\AiAgent\Chat\GovernedWriteTool;
use Webkul\AiAgent\Exceptions\ProposalException;
use Webkul\AiAgent\Models\Proposal;
use Webkul\AiAgent\Repositories\ProposalRepository;
use Webkul\AiAgent\Services\ProposalExecutor;
use Webkul\User\Models\Admin;

class ProposalController extends Controller
{
    /**
     * Create the proposal controller.
     */
    public function __construct(
        protected ProposalRepository $proposalRepository,
        protected ProposalExecutor $proposalExecutor,
    ) {}

    /**
     * Apply a change the agent proposed, after the admin approved it.
     */
    public function approve(string $id): JsonResponse
    {
        $admin = $this->admin();
        $proposal = $this->findOwned($id, $admin);

        try {
            $outcome = $this->proposalExecutor->approve($proposal, $admin);
        } catch (ProposalException $e) {
            return $this->refused($proposal, $e);
        }

        $payload = $outcome['payload'] ?? [];
        $label = GovernedWriteTool::label($proposal->tool);

        return new JsonResponse([
            'id'          => $proposal->id,
            'status'      => $outcome['proposal']->status,
            'mutated'     => $outcome['mutated'],
            'message'     => $outcome['proposal']->status === Proposal::STATUS_APPLIED
                ? trans('ai-agent::app.proposals.applied', ['action' => $label])
                : trans('ai-agent::app.proposals.failed', ['action' => $label]),
            'error'       => is_string($payload['error'] ?? null) ? $payload['error'] : null,
            'product_url' => is_string($payload['product_url'] ?? null) ? $payload['product_url'] : null,
        ]);
    }

    /**
     * Discard a change the agent proposed.
     */
    public function reject(string $id): JsonResponse
    {
        $admin = $this->admin();
        $proposal = $this->findOwned($id, $admin);

        try {
            $proposal = $this->proposalExecutor->reject($proposal);
        } catch (ProposalException $e) {
            return $this->refused($proposal, $e);
        }

        return new JsonResponse([
            'id'      => $proposal->id,
            'status'  => $proposal->status,
            'message' => trans('ai-agent::app.proposals.rejected', ['action' => GovernedWriteTool::label($proposal->tool)]),
        ]);
    }

    /**
     * Report a refused decision with the proposal's current status, so the card shows what is true.
     */
    protected function refused(Proposal $proposal, ProposalException $e): JsonResponse
    {
        return new JsonResponse([
            'id'      => $proposal->id,
            'status'  => $proposal->fresh()?->status ?? $proposal->status,
            'message' => $e->getMessage(),
        ], $e->status);
    }

    /**
     * The signed-in admin, who must have chat access.
     */
    protected function admin(): Admin
    {
        abort_unless(bouncer()->hasPermission('ai-agent'), 403, trans('admin::app.common.unauthorized'));

        $admin = auth()->guard('admin')->user();

        abort_unless($admin instanceof Admin, 403, trans('admin::app.common.unauthorized'));

        return $admin;
    }

    /**
     * The admin's own proposal; someone else's is reported as missing.
     */
    protected function findOwned(string $id, Admin $admin): Proposal
    {
        $proposal = $this->proposalRepository->findForUser($id, (int) $admin->id);

        abort_unless($proposal instanceof Proposal, 404);

        return $proposal;
    }
}
