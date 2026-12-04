<?php

namespace Webkul\AiAgent\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Webkul\AiAgent\Contracts\Changeset as ChangesetContract;

/**
 * An applied AI change, with the previous product values needed to roll it back.
 */
#[Fillable([
    'user_id',
    'source',
    'tool',
    'conversation_id',
    'proposal_id',
    'description',
    'changes',
    'status',
    'affected_count',
    'applied_at',
    'rolled_back_at',
])]
#[Table(name: 'ai_agent_changesets')]
class Changeset extends Model implements ChangesetContract
{
    public const STATUS_APPLIED = 'applied';

    public const STATUS_ROLLED_BACK = 'rolled_back';

    public const SOURCE_CHAT = 'chat';

    public const SOURCE_AUTO_ENRICHMENT = 'auto_enrichment';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes'        => 'array',
            'affected_count' => 'integer',
            'applied_at'     => 'datetime',
            'rolled_back_at' => 'datetime',
        ];
    }
}
