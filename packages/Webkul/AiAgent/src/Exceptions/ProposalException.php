<?php

namespace Webkul\AiAgent\Exceptions;

use RuntimeException;

/**
 * Why an agent proposal cannot be approved or rejected, with the HTTP status to answer with.
 */
class ProposalException extends RuntimeException
{
    /**
     * Create the proposal exception.
     */
    public function __construct(
        string $message,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }

    /**
     * The proposal was already approved, rejected or expired.
     */
    public static function alreadyDecided(): self
    {
        return new self(trans('ai-agent::app.proposals.already-decided'), 409);
    }

    /**
     * The proposal is older than the approval window.
     */
    public static function expired(): self
    {
        return new self(trans('ai-agent::app.proposals.expired'), 410);
    }

    /**
     * The admin may no longer run the proposed tool.
     */
    public static function forbidden(): self
    {
        return new self(trans('ai-agent::app.proposals.forbidden'), 403);
    }

    /**
     * No active AI platform is left to run the proposal with.
     */
    public static function noPlatform(): self
    {
        return new self(trans('ai-agent::app.common.no-platform'), 422);
    }

    /**
     * The proposed tool threw while running.
     */
    public static function failed(): self
    {
        return new self(trans('ai-agent::app.proposals.failed-generic'), 500);
    }
}
