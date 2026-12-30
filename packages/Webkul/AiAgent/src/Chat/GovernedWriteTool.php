<?php

namespace Webkul\AiAgent\Chat;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\ToolNameResolver;
use Stringable;
use Webkul\AiAgent\Events\AiChangeProposed;
use Webkul\AiAgent\Models\Changeset;
use Webkul\AiAgent\Repositories\ProposalRepository;
use Webkul\AiAgent\Services\ChangesetRecorder;

/**
 * Wraps a write tool so the approval mode is enforced on the server.
 *
 * In review mode a call is stored as a proposal and nothing is written until the
 * admin approves it. In every other mode the call runs and, when it reports a
 * change, is recorded as a changeset with the previous product values.
 */
class GovernedWriteTool implements Tool
{
    /**
     * Create the governed write tool.
     */
    public function __construct(
        protected Tool $tool,
        protected ChatContext $context,
        protected ProposalRepository $proposalRepository,
        protected ChangesetRecorder $changesetRecorder,
    ) {}

    /**
     * The wrapped tool's name, so the model and the registry see the same tool.
     */
    public function name(): string
    {
        return ToolNameResolver::resolve($this->tool);
    }

    /**
     * The wrapped tool's description.
     */
    public function description(): Stringable|string
    {
        return $this->tool->description();
    }

    /**
     * The wrapped tool's schema.
     */
    public function schema(JsonSchema $schema): array
    {
        return $this->tool->schema($schema);
    }

    /**
     * Propose the call in review mode, otherwise run and record it.
     */
    public function handle(Request $request): Stringable|string
    {
        if ($this->context->approvalMode()->requiresApproval()) {
            return $this->propose($request);
        }

        return $this->runRecorded($request)[0];
    }

    /**
     * Run a call the admin approved, recording the changeset against the proposal.
     *
     * @return array{0: Stringable|string, 1: ?Changeset}
     */
    public function runApproved(Request $request, string $proposalId): array
    {
        return $this->runRecorded($request, $proposalId);
    }

    /**
     * Translated action label for a tool name, for approval cards and replies.
     */
    public static function label(string $tool): string
    {
        $key = 'ai-agent::app.proposals.tools.'.Str::kebab(Str::camel($tool));

        return Lang::has($key) ? trans($key) : trans('ai-agent::app.proposals.tools.default', ['tool' => $tool]);
    }

    /**
     * Run the wrapped tool and record a changeset when it reports a change.
     *
     * @return array{0: Stringable|string, 1: ?Changeset}
     */
    protected function runRecorded(Request $request, ?string $proposalId = null): array
    {
        $arguments = $request->all();

        [$result, $snapshot] = $this->changesetRecorder->capture($arguments, fn (): Stringable|string => $this->tool->handle($request));

        $payload = ToolPayload::decode($result);

        if (! ToolPayload::reportsMutation($payload)) {
            return [$result, null];
        }

        $updated = $payload['result']['updated'] ?? null;

        return [$result, $this->changesetRecorder->record(
            $this->context, $this->name(), $arguments, $snapshot, $proposalId,
            is_numeric($updated) ? (int) $updated : null,
        )];
    }

    /**
     * Store the call as a pending proposal and tell the model it was not applied.
     */
    protected function propose(Request $request): string
    {
        $proposal = $this->proposalRepository->propose($this->context, $this->name(), $request->all());

        event(new AiChangeProposed($proposal));

        return (string) json_encode([
            'result'   => [
                'status'  => 'awaiting_approval',
                'message' => 'Not applied yet. The change is waiting for the user to approve it on the card shown in the chat. Do not call this tool again for the same change; summarise what will change and ask the user to review it.',
            ],
            'mutated'  => false,
            'proposal' => [
                'id'        => $proposal->id,
                'tool'      => $proposal->tool,
                'label'     => self::label($proposal->tool),
                'arguments' => $proposal->arguments,
            ],
        ]);
    }
}
