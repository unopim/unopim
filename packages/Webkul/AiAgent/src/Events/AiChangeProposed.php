<?php

namespace Webkul\AiAgent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Webkul\AiAgent\Models\Proposal;

/**
 * Dispatched when an agent write call is held for the admin's approval.
 */
class AiChangeProposed
{
    use Dispatchable;

    /**
     * Create the ai change proposed.
     */
    public function __construct(
        public readonly Proposal $proposal,
    ) {}
}
