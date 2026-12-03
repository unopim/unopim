<?php

namespace Webkul\AiAgent\Chat;

use Illuminate\Support\Facades\Cache;

/**
 * Stop requests for running chat turns, shared through the cache so the
 * request or queue worker generating the turn sees them.
 */
class ChatCancellation
{
    /**
     * How long a stop request is kept, comfortably longer than any turn.
     */
    public const TTL_SECONDS = 900;

    /**
     * Ask the admin's turn with this request id to stop.
     */
    public function request(int $userId, string $requestId): void
    {
        Cache::put($this->key($userId, $requestId), true, self::TTL_SECONDS);
    }

    /**
     * Whether the turn of this context was asked to stop.
     */
    public function requested(ChatContext $context): bool
    {
        if (! $context->user || ! $context->requestId) {
            return false;
        }

        return Cache::has($this->key((int) $context->user->id, $context->requestId));
    }

    protected function key(int $userId, string $requestId): string
    {
        return "ai-agent:chat-cancel:{$userId}:{$requestId}";
    }
}
