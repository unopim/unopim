<?php

namespace Webkul\SmartImport\Jobs;

use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Media\MediaCollector;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Publisher;

/**
 * Gets the images of a run, writes its import file, then imports it. Works in slices, since a queue gives a job that
 * takes long to another worker.
 */
class FetchMedia extends RunJob
{
    /**
     * Resume media collection or CSV publication from the previous slice.
     *
     * @param  array{0: int, 1: int, 2: int, 3: int}|null  $writing  Where writing the import file goes on, once all images are fetched
     */
    public function __construct(
        SmartImportRun $run,
        public int $after = 0,
        public ?array $writing = null
    ) {
        parent::__construct($run);
    }

    protected function work(): void
    {
        $started = microtime(true);

        if ($this->writing === null) {
            $reached = resolve(MediaCollector::class)->collect($this->run, $this->after, self::SLICE_SECONDS);

            if ($reached !== null) {
                $this->run->touch();

                $this->next(new self($this->run, $reached));

                return;
            }
        }

        $publisher = resolve(Publisher::class);
        $writing = $publisher->writeSlice($this->run, $this->writing, max(0, self::SLICE_SECONDS - (int) ceil(microtime(true) - $started)));

        if (! $publisher->isWritten($writing)) {
            $this->run->touch();

            $this->next(new self($this->run, $this->after, $writing));

            return;
        }

        if ($this->hasMovedOn($this->run->refresh())) {
            return;
        }

        if ($publisher->handOver($this->run, $writing) === null) {
            $this->run->update(['state' => RunState::Failed, 'error' => SmartImportRun::failure('smart-import::app.errors.nothing-to-import')]);
        }
    }

    /**
     * Parts of the import file are removed only when the run was marked failed, as another worker may still write them.
     */
    public function failed(?\Throwable $exception): void
    {
        if ($this->markFailed($exception)) {
            resolve(Publisher::class)->discard($this->run);
        }
    }

    /**
     * @return list<RunState>
     */
    protected function states(): array
    {
        return [RunState::Importing];
    }

    /**
     * Once the import file is handed to the importer, the importer's outcome decides the run's state.
     */
    protected function hasMovedOn(SmartImportRun $run): bool
    {
        return parent::hasMovedOn($run)
            || ($run->job_track_id !== null && $run->importing_since !== null && $run->jobTrack()->where('created_at', '>=', $run->importing_since)->exists());
    }
}
