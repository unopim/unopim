<?php

namespace Webkul\DataTransfer\Jobs\Export;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Webkul\DataTransfer\Helpers\Export as ExportHelper;
use Webkul\DataTransfer\Services\JobLogger;

class Completed implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds to wait before checking again for batches still running from before a resume.
     */
    public const RUNNING_BATCH_RECHECK_DELAY = 15;

    /**
     * Fail on the first exception; releases while waiting on running batches do not count.
     */
    public $maxExceptions = 1;

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected $export,
        protected $jobTrackId,
        protected $exportBuffer,
        protected ?string $runToken = null
    ) {}

    /**
     * Keep waiting on running batches no longer than the longest an export may run.
     */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addSeconds(ExportTrackBatch::MAX_TIMEOUT);
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $exportHelper = resolve(ExportHelper::class)
            ->setExport($this->export)
            ->setLogger(JobLogger::make($this->jobTrackId));

        if ($exportHelper->shouldStop() || $exportHelper->isSuperseded($this->runToken)) {
            JobLogger::make($this->jobTrackId)->info('Export Completed job skipped — export was stopped.');

            return;
        }

        if ($this->export->batches()->where('state', ExportHelper::STATE_PROCESSING)->exists()) {
            $this->release(self::RUNNING_BATCH_RECHECK_DELAY);

            return;
        }

        $exportHelper
            ->flush($this->exportBuffer)
            ->completed();

        if ($this->exportBuffer && method_exists($this->exportBuffer, 'delete')) {
            $this->exportBuffer->delete();
        }

        Cache::forget('export_init_'.$this->export->id);
    }

    /**
     * Mark the export as failed and record the reason.
     */
    public function failed(\Throwable $exception): void
    {
        JobLogger::make($this->jobTrackId)->error("Export Completed job failed: {$exception->getMessage()}", [
            'exception' => $exception->getTraceAsString(),
        ]);

        $this->export->refresh()->forceFill([
            'state'        => ExportHelper::STATE_FAILED,
            'errors'       => array_merge((array) $this->export->errors, [$exception->getMessage()]),
            'completed_at' => now(),
        ])->save();
    }
}
