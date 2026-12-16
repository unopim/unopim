<?php

namespace Webkul\AiAgent\Repositories;

use Illuminate\Support\Collection;
use Webkul\AiAgent\Models\Agent;
use Webkul\Core\Eloquent\Repository;

class AgentRepository extends Repository
{
    /**
     * Specify Model class name.
     */
    public function model(): string
    {
        return Agent::class;
    }

    /**
     * Get active agents for dropdowns.
     *
     * @return Collection
     */
    public function getActiveList()
    {
        return $this->model
            ->where('status', true)
            ->select('id', 'name as label')
            ->get();
    }

    /**
     * Determine whether any agent uses the given credential.
     */
    public function isCredentialInUse(int $credentialId): bool
    {
        return $this->model->newQuery()->where('credentialId', $credentialId)->exists();
    }
}
