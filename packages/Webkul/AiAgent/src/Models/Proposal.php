<?php

namespace Webkul\AiAgent\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Webkul\AiAgent\Contracts\Proposal as ProposalContract;

/**
 * One agent write call held until the admin who asked for it approves or rejects it.
 *
 * `context` keeps the catalog scope and AI platform of the turn, so an approved
 * call runs against the same channel, locale and product it was proposed for.
 */
#[Fillable([
    'user_id',
    'conversation_id',
    'tool',
    'arguments',
    'context',
    'status',
    'result',
    'changeset_id',
    'decided_at',
])]
#[Table(name: 'ai_agent_proposals')]
class Proposal extends Model implements ProposalContract
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPLYING = 'applying';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    public const TTL_HOURS = 24;

    /**
     * Whether the proposal is too old to be approved.
     */
    public function isExpired(): bool
    {
        return $this->created_at !== null && $this->created_at->lt(now()->subHours(self::TTL_HOURS));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'arguments'    => 'array',
            'context'      => 'array',
            'result'       => 'array',
            'changeset_id' => 'integer',
            'decided_at'   => 'datetime',
        ];
    }
}
