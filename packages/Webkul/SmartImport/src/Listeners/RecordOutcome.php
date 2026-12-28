<?php

namespace Webkul\SmartImport\Listeners;

use Webkul\DataTransfer\Contracts\JobTrack;
use Webkul\SmartImport\Models\SmartImportRunProxy;
use Webkul\SmartImport\Publishing\Outcome;

class RecordOutcome
{
    /**
     * Record import completion against the Smart Import run linked to the job.
     */
    public function __construct(
        protected Outcome $outcome
    ) {}

    /**
     * Record the outcome of the run the finished import belongs to.
     */
    public function handle(JobTrack $track): void
    {
        $run = SmartImportRunProxy::query()->where('job_track_id', $track->id)->first();

        if ($run) {
            $this->outcome->record($run);
        }
    }
}
