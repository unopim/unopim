<?php

namespace Webkul\AiAgent\Chat;

use Illuminate\Support\Facades\Cache;

/**
 * Server-side approval for destructive agent tools. A tool call first proposes
 * its action; it may run only when the same admin repeats the same action in a
 * later turn of the same conversation whose message is an explicit yes. The
 * model cannot approve its own call, whatever its arguments or instructions say.
 */
class ToolConfirmation
{
    /**
     * Minutes a proposed action waits for the admin's answer.
     */
    protected const int TTL_MINUTES = 10;

    /**
     * Admin replies that approve the proposed action, including the chat widget's confirm button.
     */
    protected const string AFFIRMATIVE = '/^\s*(?:yes|y|yeah|yep|ok|okay|sure|confirm|confirmed|proceed|go ahead|do it)(?:[\s,.!]+(?:please|proceed|go ahead|do it|confirm|confirmed|delete(?:\s+(?:it|them|all))?))*[\s,.!]*$/i';

    protected const string NEGATIVE = '/^\s*(?:no|n|nope|nah|cancel|stop|abort|don\'?t|do not)\b/i';

    /**
     * Whether the admin approved this exact action after it was proposed; an approval is used once.
     *
     * @param  array<int, string>  $subjects
     */
    public function consume(ChatContext $context, string $action, array $subjects): bool
    {
        $key = $this->key($context, $action, $subjects);

        $proposedInTurn = Cache::get($key);

        if (
            ! is_string($proposedInTurn)
            || $proposedInTurn === $this->turn($context)
            || ! preg_match(self::AFFIRMATIVE, $context->message)
        ) {
            return false;
        }

        return Cache::pull($key) !== null;
    }

    /**
     * Record that the current turn proposed this action and now waits for the admin.
     *
     * @param  array<int, string>  $subjects
     */
    public function propose(ChatContext $context, string $action, array $subjects): void
    {
        $key = $this->key($context, $action, $subjects);

        if ($this->declinesPendingProposal($context, $key)) {
            Cache::forget($key);

            return;
        }

        Cache::put($key, $this->turn($context), now()->addMinutes(self::TTL_MINUTES));
    }

    protected function declinesPendingProposal(ChatContext $context, string $key): bool
    {
        $proposedInTurn = Cache::get($key);

        return is_string($proposedInTurn)
            && $proposedInTurn !== $this->turn($context)
            && preg_match(self::NEGATIVE, $context->message) === 1;
    }

    /**
     * Cache key of one proposed action, scoped to its admin and conversation and blind to subject order.
     *
     * @param  array<int, string>  $subjects
     */
    protected function key(ChatContext $context, string $action, array $subjects): string
    {
        $subjects = array_values(array_unique($subjects));

        sort($subjects, SORT_STRING);

        return 'ai-agent:tool-confirmation:'.hash('xxh128', (string) json_encode([
            $context->user?->id,
            $context->conversationId,
            $action,
            $subjects,
        ]));
    }

    /**
     * Identity of the admin message being answered; a transport retry keeps its request id.
     */
    protected function turn(ChatContext $context): string
    {
        return $context->requestId ?? hash('xxh128', count($context->history).'|'.$context->message);
    }
}
