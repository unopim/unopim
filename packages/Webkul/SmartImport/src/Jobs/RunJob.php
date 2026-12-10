<?php

namespace Webkul\SmartImport\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Exceptions\InvalidRecipeException;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use Webkul\SmartImport\Models\SmartImportRun;

/**
 * Work on a run in the name of the admin who owns it.
 */
abstract class RunJob implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds a slice of long work runs before the job queues the rest, well within the queue's 90-second retry time.
     */
    protected const int SLICE_SECONDS = 40;

    public int $tries = 1;

    public int $timeout;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public SmartImportRun $run)
    {
        $this->timeout = (int) config('smart_import.limits.job_seconds');
    }

    /**
     * A worker keeps its guard between jobs, so the owner is set before and forgotten after.
     */
    public function handle(): void
    {
        $guard = auth()->guard('admin');

        $previous = $guard->user();

        $guard->forgetUser();

        if ($this->run->admin) {
            $guard->setUser($this->run->admin);
        }

        try {
            $this->work();
        } finally {
            $guard->forgetUser();

            if ($previous) {
                $guard->setUser($previous);
            }
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $this->run->update([
            'state' => RunState::Failed,
            'error' => $this->message($exception),
        ]);
    }

    abstract protected function work(): void;

    /**
     * Only messages written for users are shown; others may hold internal details.
     */
    protected function message(?\Throwable $exception): string
    {
        return $exception instanceof UnreadableFileException
            || $exception instanceof InvalidRecipeException
                ? $exception->getMessage()
                : trans('smart-import::app.errors.unexpected');
    }
}
