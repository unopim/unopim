<?php

namespace Webkul\DataTransfer\Jobs\Export;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Webkul\DataTransfer\Contracts\JobTrack as JobTrackContract;
use Webkul\DataTransfer\Helpers\Export as ExportHelper;
use Webkul\DataTransfer\Services\JobLogger;

class ResumeExport implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected JobTrackContract $export
    ) {}

    /**
     * Re-dispatch the pending batches of the resumed export.
     */
    public function handle(ExportHelper $exportHelper): void
    {
        $exportHelper->setExport($this->export)
            ->setLogger(JobLogger::make($this->export->id));

        if ($exportHelper->shouldStop()) {
            return;
        }

        $exportHelper->start();
    }
}
