<?php

namespace Webkul\DataTransfer\Tests\Support;

use Webkul\DataTransfer\Contracts\JobTrackBatch as JobTrackBatchContract;

class IndexingTestImporter extends FilelessTestImporter
{
    protected bool $indexingRequired = true;

    /**
     * Ids of the batches handed to indexBatch().
     *
     * @var array<int, int>
     */
    public array $indexedBatchIds = [];

    /**
     * Record the batch handed to the index step.
     */
    public function indexBatch(JobTrackBatchContract $batch): bool
    {
        $this->indexedBatchIds[] = $batch->id;

        return true;
    }
}
