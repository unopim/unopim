<?php

namespace Webkul\DataTransfer\Jobs\Import;

use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Psr\Log\LoggerInterface;
use Webkul\DataTransfer\Contracts\JobTrack;
use Webkul\DataTransfer\Helpers\Error;
use Webkul\DataTransfer\Helpers\Import as ImportHelper;
use Webkul\DataTransfer\Services\JobLogger;
use Webkul\DataTransfer\Services\JobTypeGate;
use Webkul\User\Models\AdminProxy;

class ImportTrackBatch implements ShouldQueue
{
    use Batchable;
    use Queueable;

    /**
     * Most validation errors written to the job log.
     */
    public const int MAX_LOGGED_ERRORS = 100;

    /**
     * Most row numbers listed on one of those log lines.
     */
    public const int MAX_LOGGED_ROWS = 20;

    public $tries = 3;

    public $timeout = 0; // Adjust as needed

    /**
     * Create a new job instance.
     *
     * @param  mixed  $importBatch
     */
    public function __construct(
        protected $importBatch
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Set owner every job — a persistent worker retains a stale guard between jobs; finally clears it to avoid leaks.
        $user = AdminProxy::find($this->importBatch->user_id);

        if ($user) {
            auth()->guard('admin')->setUser($user);
        }

        try {
            $this->runImport();
        } finally {
            auth()->guard('admin')->forgetUser();
        }
    }

    /**
     * Run the import pipeline for the tracked batch.
     *
     * The track is refreshed first so that a duplicate or stale delivery cannot
     * restart a track that has already reached a terminal state.
     *
     * Validation can persist pending batches even when it fails or exceeds the
     * configured error limit, so the pipeline stops before scheduling them.
     */
    protected function runImport(): void
    {
        $this->importBatch->refresh();

        if (in_array($this->importBatch->state, [ImportHelper::STATE_FAILED, ImportHelper::STATE_CANCELLED, ImportHelper::STATE_COMPLETED], true)) {
            return;
        }

        $importHelper = resolve(ImportHelper::class);

        $importHelper->setImport($this->importBatch);

        $logger = JobLogger::make($this->importBatch->id);

        $importHelper->setLogger($logger);

        if ($this->importBatch instanceof JobTrack && app(JobTypeGate::class)->hidesTrack($this->importBatch)) {
            $this->refuseHiddenType($logger);

            return;
        }

        $logger->info(trans('data_transfer::app.job.started'));

        // Set started_at now so the tracker timer begins from the validation phase.
        $importHelper->stateUpdate(ImportHelper::STATE_VALIDATING, ['started_at' => now()]);

        $import = $importHelper->validate();

        $this->importBatch = $import->getImport();

        $mustStop = $import->isErrorLimitExceeded() || $this->importBatch->state === ImportHelper::STATE_FAILED || $this->rejectedEveryRow();

        $this->logValidationErrors($import->getErrorHelper(), $logger, $mustStop ? 'error' : 'warning');

        if ($mustStop) {
            $importHelper->stateUpdate(ImportHelper::STATE_FAILED, ['completed_at' => now()]);

            $logger->error(trans('data_transfer::app.job.stopped', [
                'count' => $this->importBatch->errors_count,
            ]));

            return;
        }

        if ($this->importBatch->invalid_rows_count > 0) {
            $logger->warning(trans('data_transfer::app.job.rows-skipped', [
                'count' => $this->importBatch->invalid_rows_count,
                'total' => $this->importBatch->processed_rows_count,
            ]));
        }

        if ($import->isValid() && $this->importBatch->state === ImportHelper::STATE_VALIDATED) {
            // Don't overwrite started_at — it was set at validation start
            $importHelper->started(preserveStartedAt: true);
        }

        $pendingBatch = $this->importBatch->batches->where('state', ImportHelper::STATE_PENDING)->first();

        if ($pendingBatch) {
            try {
                $importHelper->start(null, $this->queue);
            } catch (\Exception $e) {
                $this->importBatch->state = ImportHelper::STATE_FAILED;
                $this->importBatch->errors = [$e->getMessage()];
                $this->importBatch->save();

                $logger->error("Import process failed: {$e->getMessage()}", [
                    'exception' => $e->getTraceAsString(),
                ]);

                return;
            }
        } elseif ($importHelper->isLinkingRequired()) {
            $importHelper->linking();
        } elseif ($this->importBatch->batches->isEmpty() && $this->importBatch->state !== ImportHelper::STATE_COMPLETED) {
            $importHelper->completedWithoutBatches();
        } else {
            $importHelper->completed();
        }

        $state = match ($this->importBatch->state) {
            ImportHelper::STATE_LINKING  => $importHelper->isIndexingRequired() ? ImportHelper::STATE_INDEXING : ImportHelper::STATE_COMPLETED,
            ImportHelper::STATE_INDEXING => ImportHelper::STATE_COMPLETED,
            default                      => ImportHelper::STATE_COMPLETED,
        };

        $importHelper->stats($state);
    }

    /**
     * Whether validation reported errors and left no row to import.
     */
    protected function rejectedEveryRow(): bool
    {
        return $this->importBatch->errors_count > 0 && $this->importBatch->batches->isEmpty();
    }

    /**
     * Write the first validation errors to the job log, so rows that were skipped or that
     * stopped the import are visible there and not only in the error report.
     *
     * Errors not tied to a row come first, so that the limit never hides an exception
     * that failed the whole validation.
     *
     * Messages carry raw row values, so line breaks are flattened to keep one
     * record per line and stop a cell from forging extra log entries.
     */
    protected function logValidationErrors(Error $errorHelper, LoggerInterface $logger, string $level): void
    {
        $importErrors = $rowErrors = [];

        foreach ($errorHelper->getAllErrorsGroupedByCode() as $groupedErrors) {
            foreach ($groupedErrors as $message => $rowNumbers) {
                if (empty($rowNumbers)) {
                    $importErrors[] = $message;
                } elseif (count($rowErrors) < self::MAX_LOGGED_ERRORS) {
                    $rowErrors[] = 'Row(s) '.$this->listRowNumbers($rowNumbers).': '.$message;
                }
            }
        }

        foreach (array_slice([...$importErrors, ...$rowErrors], 0, self::MAX_LOGGED_ERRORS) as $error) {
            $logger->log($level, str_replace(["\r\n", "\r", "\n"], ' ', (string) $error));
        }
    }

    /**
     * List the first row numbers, followed by how many more there are.
     */
    protected function listRowNumbers(array $rowNumbers): string
    {
        $list = implode(', ', array_slice($rowNumbers, 0, self::MAX_LOGGED_ROWS));
        $remaining = count($rowNumbers) - self::MAX_LOGGED_ROWS;

        return $remaining > 0 ? "{$list}, ... (+{$remaining})" : $list;
    }

    /**
     * Fail a track whose job type was switched off after it was queued.
     */
    protected function refuseHiddenType(LoggerInterface $logger): void
    {
        $message = trans('data_transfer::app.job.module-disabled', ['type' => $this->importBatch->jobInstance?->entity_type]);

        $logger->error($message);

        $this->importBatch->state = ImportHelper::STATE_FAILED;
        $this->importBatch->errors = [$message];
        $this->importBatch->save();
    }

    public function failed(\Throwable $exception): void
    {
        $logger = JobLogger::make($this->importBatch->id);

        $logger->error("ImportTrackBatch failed: {$exception->getMessage()}", [
            'exception' => $exception->getTraceAsString(),
        ]);

        $this->importBatch->state = ImportHelper::STATE_FAILED;
        $this->importBatch->errors = [$exception->getMessage()];
        $this->importBatch->save();
    }
}
