<?php

namespace Webkul\AiAgent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Webkul\AiAgent\Models\Changeset;
use Webkul\AiAgent\Models\Proposal;

/**
 * Dispatched after an approved agent write call ran; the changeset is null when the tool changed nothing.
 */
class AiChangeApproved
{
    use Dispatchable;

    /**
     * Create the ai change approved.
     */
    public function __construct(
        public readonly Proposal $proposal,
        public readonly ?Changeset $changeset,
    ) {}
}
