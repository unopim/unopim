<?php

namespace Webkul\SmartImport\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Webkul\Core\Platform\Module;
use Webkul\Core\Platform\ModuleGate;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Exceptions\InvalidRecipeException;
use Webkul\SmartImport\Exceptions\RunFailureException;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Models\SmartImportRunProxy;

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

    /**
     * Chain of jobs this one belongs to; a job queued from outside a chain starts a new one, and later jobs carry it on.
     */
    public ?int $chain = null;

    /**
     * Bind a slice to its run and apply the configured worker timeout.
     */
    public function __construct(
        public SmartImportRun $run
    ) {
        $this->timeout = (int) config('smart_import.limits.job_seconds');
    }

    /**
     * A worker keeps its guard between jobs, so the owner is set before and forgotten after.
     */
    public function handle(): void
    {
        if (! $this->claim()) {
            return;
        }

        if (! resolve(ModuleGate::class)->enabled(Module::Pim)) {
            $this->failed(new RunFailureException('data_transfer::app.job.module-disabled', ['type' => 'products']));

            return;
        }

        $owner = $this->run->admin;

        if (! $owner?->status) {
            $this->failed(new RunFailureException('admin::app.common.unauthorized'));

            return;
        }

        $guard = auth()->guard('admin');
        $previous = $guard->user();
        $guard->setUser($owner);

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
     * Whether the job may still work on the run: the run is in a state the job works in, and no later chain took it over,
     * as when a run marked failed is checked again while slices of the earlier check are still queued.
     */
    protected function claim(): bool
    {
        $this->run->refresh();

        if ($this->hasMovedOn($this->run)) {
            return false;
        }

        if ($this->chain === null) {
            $chain = (int) $this->run->chain;
            $claimed = SmartImportRunProxy::query()->whereKey($this->run->id)
                ->where('chain', $chain)->where('state', $this->run->state)->increment('chain');

            if ($claimed !== 1) {
                return false;
            }

            $this->chain = $chain + 1;
            $this->run->refresh();

            return true;
        }

        return (int) $this->run->chain === $this->chain;
    }

    /**
     * Queue a job that carries on this job's chain.
     */
    protected function next(RunJob $job): PendingDispatch
    {
        $job->chain = $this->chain;

        return dispatch($job);
    }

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

        return SmartImportRunProxy::query()
            ->whereKey($run->id)
            ->when($isRetry, fn (Builder $query): Builder => $query->whereIn('state', $this->states()))
            ->when($this->chain !== null, fn (Builder $query): Builder => $query->where('chain', $this->chain))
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
        return match (true) {
            $exception instanceof RunFailureException     => SmartImportRun::failure($exception->key, $exception->replace),
            $exception instanceof InvalidRecipeException  => $exception->getMessage(),
            default                                       => SmartImportRun::failure('smart-import::app.errors.unexpected'),
        };
    }
}
