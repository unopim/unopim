<?php

namespace Webkul\AiAgent\Enums;

/**
 * How the agent may run write tools, from `general.magic_ai.agentic_pim.approval_mode`.
 */
enum ApprovalMode: string
{
    case Auto = 'auto';

    case Review = 'review';

    case Suggest = 'suggest';

    /**
     * Resolve the configured mode; an empty or unknown value means Auto.
     */
    public static function fromConfig(): self
    {
        return self::tryFrom((string) core()->getConfigData('general.magic_ai.agentic_pim.approval_mode')) ?? self::Auto;
    }

    /**
     * Whether the model may be offered write tools at all.
     */
    public function offersWriteTools(): bool
    {
        return $this !== self::Suggest;
    }

    /**
     * Whether a write tool call must wait for the admin's approval.
     */
    public function requiresApproval(): bool
    {
        return $this === self::Review;
    }
}
