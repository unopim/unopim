<?php

namespace Webkul\AiAgent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Webkul\AiAgent\Models\Proposal;

/**
 * Dispatched when an agent write call is rejected by the admin.
 */
class AiChangeRejected
{
    use Dispatchable;

    /**
     * Create the ai change rejected.
     */
    public function __construct(
        public readonly Proposal $proposal,
    ) {}
}
