<?php

namespace Webkul\SmartImport\Jobs;

use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Media\MediaCollector;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Publisher;

/**
 * Gets the images of a run, then imports it. Works in slices, since a queue gives a job that takes long to another worker.
 */
class FetchMedia extends RunJob
{
    public function __construct(SmartImportRun $run, public int $after = 0)
    {
        parent::__construct($run);
    }

    protected function work(): void
    {
        $reached = resolve(MediaCollector::class)->collect($this->run, $this->after, self::SLICE_SECONDS);

        if ($reached !== null) {
            $this->run->touch();

            self::dispatch($this->run, $reached);

            return;
        }

        if (resolve(Publisher::class)->publish($this->run) === null) {
            $this->run->update(['state' => RunState::Failed, 'error' => trans('smart-import::app.errors.nothing-to-import')]);
        }
    }
}
