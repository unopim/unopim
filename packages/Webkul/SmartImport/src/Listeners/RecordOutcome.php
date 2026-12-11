<?php

namespace Webkul\SmartImport\Listeners;

use Webkul\DataTransfer\Contracts\JobTrack;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Outcome;

class RecordOutcome
{
    public function __construct(protected Outcome $outcome) {}

    /**
     * Record the outcome of the run the finished import belongs to.
     */
    public function handle(JobTrack $track): void
    {
        $run = SmartImportRun::query()->where('job_track_id', $track->id)->first();

        if ($run) {
            $this->outcome->record($run);
        }
    }
}
