<?php

namespace Webkul\AiAgent\Chat;

use Illuminate\Support\Facades\Cache;

/**
 * Stop requests for running chat turns and other AI requests, shared through
 * the cache so the request or queue worker doing the work sees them.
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
        return $this->requestedBy($context->user?->id, $context->requestId);
    }

    /**
     * Whether the admin asked their AI request with this id to stop.
     */
    public function requestedBy(?int $userId, ?string $requestId): bool
    {
        if (! $userId || ! $requestId) {
            return false;
        }

        return Cache::has($this->key($userId, $requestId));
    }

    /**
     * Scope a cancellation request to its admin.
     */
    protected function key(int $userId, string $requestId): string
    {
        return "ai-agent:chat-cancel:{$userId}:{$requestId}";
    }
}
