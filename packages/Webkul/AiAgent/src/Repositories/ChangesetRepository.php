<?php

namespace Webkul\AiAgent\Repositories;

use Webkul\AiAgent\Models\Changeset;
use Webkul\Core\Eloquent\Repository;

class ChangesetRepository extends Repository
{
    /**
     * Specify Model class name.
     */
    public function model(): string
    {
        return Changeset::class;
    }

    /**
     * Find an applied changeset that can still be rolled back.
     */
    public function findApplied(int $id): ?Changeset
    {
        return $this->model->newQuery()
            ->where('id', $id)
            ->where('status', Changeset::STATUS_APPLIED)
            ->first();
    }

    /**
     * Atomically mark an applied changeset as rolled back; false when another request already did.
     */
    public function markRolledBack(int $id): bool
    {
        return $this->model->newQuery()
            ->where('id', $id)
            ->where('status', Changeset::STATUS_APPLIED)
            ->update(['status' => Changeset::STATUS_ROLLED_BACK, 'rolled_back_at' => now()]) === 1;
    }
}
