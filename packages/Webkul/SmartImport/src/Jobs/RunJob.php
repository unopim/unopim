<?php

namespace Webkul\SmartImport\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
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

    /**
     * A job that outlives the queue's retry time is given to a second worker, which reports it failed for too many
     * attempts while the first may still run it or have moved the run on; such a report marks only a run still in a
     * state this job works in.
     */
    public function failed(?\Throwable $exception): void
    {
        $this->markFailed($exception);
    }

    abstract protected function work(): void;

    /**
     * Whether the run was marked failed.
     */
    protected function markFailed(?\Throwable $exception): bool
    {
        $run = $this->run->fresh();
        $isRetry = $exception instanceof MaxAttemptsExceededException;

        if ($run === null || ($isRetry && $this->hasMovedOn($run))) {
            return false;
        }

        return SmartImportRun::query()
            ->whereKey($run->id)
            ->when($isRetry, fn (Builder $query): Builder => $query->whereIn('state', $this->states()))
            ->update([
                'state' => RunState::Failed,
                'error' => $this->message($exception),
            ]) === 1;
    }

    /**
     * States a run is in while this job works on it.
     *
     * @return list<RunState>
     */
    protected function states(): array
    {
        return array_values(array_filter(RunState::cases(), fn (RunState $state): bool => $state->isBusy()));
    }

    protected function hasMovedOn(SmartImportRun $run): bool
    {
        return ! in_array($run->state, $this->states(), true);
    }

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
