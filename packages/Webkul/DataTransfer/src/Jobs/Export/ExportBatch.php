<?php

namespace Webkul\DataTransfer\Jobs\Export;

use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Webkul\DataTransfer\Helpers\Export as ExportHelper;
use Webkul\DataTransfer\Services\JobLogger;

class ExportBatch implements ShouldQueue
{
    use Batchable, \Illuminate\Foundation\Queue\Queueable;

    public $tries = 3;

    /**
     * @var int
     */
    public $timeout = 600;

    /**
     * Create a new job instance.
     *
     * @param  mixed  $exportBatch
     */
    public function __construct(
        protected $exportBatch,
        protected $filePath,
        protected $jobTrackId,
        protected $exportBuffer,
        protected ?string $runToken = null
    ) {
        $count = is_countable($exportBatch->data ?? null) ? count($exportBatch->data) : 0;

        $this->timeout = max(600, $count * 3);
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $logger = JobLogger::make($this->jobTrackId);

        $exportHelper = resolve(ExportHelper::class)
            ->setExport($this->exportBatch->jobTrack)
            ->setLogger($logger)
            ->setExportBuffer($this->exportBuffer);

        if ($exportHelper->shouldStop()) {
            $logger->info("ExportBatch #{$this->exportBatch->id} skipped — export was stopped.");

            $this->handBackInterruptedBatch();

            $this->batch()?->cancel();

            return;
        }

        if ($this->exportBatch->state !== ExportHelper::STATE_PROCESSING && $exportHelper->isSuperseded($this->runToken)) {
            $logger->info("ExportBatch #{$this->exportBatch->id} skipped — the export was resumed by a newer run.");

            $this->batch()?->cancel();

            return;
        }

        $this->exportBatch->forceFill(['state' => ExportHelper::STATE_PROCESSING])->save();

        $exportHelper->heartbeat(force: true);

        $logger->info("ExportBatch #{$this->exportBatch->id} started processing.");

        $exportHelper->getTypeExporter()
            ->exportBatch($this->exportBatch, $this->filePath);

        $logger->info("ExportBatch #{$this->exportBatch->id} completed.");
    }

    /**
     * Return a batch an earlier attempt of this job left processing to pending, so the next resume exports it.
     */
    protected function handBackInterruptedBatch(): void
    {
        if ($this->exportBatch->state === ExportHelper::STATE_PROCESSING) {
            $this->exportBatch->forceFill(['state' => ExportHelper::STATE_PENDING])->save();
        }
    }

    /**
     * Mark the batch and its export job as failed so the tracker stops showing it as processing, and drop the buffer.
     */
    public function failed(\Throwable $exception): void
    {
        JobLogger::make($this->jobTrackId)->error("ExportBatch #{$this->exportBatch->id} failed: {$exception->getMessage()}", [
            'batch_id'  => $this->exportBatch->id,
            'exception' => $exception->getTraceAsString(),
        ]);

        $this->exportBatch->state = ExportHelper::STATE_FAILED;
        $this->exportBatch->save();

        $jobTrack = $this->exportBatch->jobTrack()->first();

        if ($jobTrack && $jobTrack->state !== ExportHelper::STATE_FAILED) {
            $jobTrack->forceFill([
                'state'        => ExportHelper::STATE_FAILED,
                'errors'       => array_merge((array) $jobTrack->errors, [$exception->getMessage()]),
                'completed_at' => now(),
            ])->save();
        }

        if ($this->exportBuffer && method_exists($this->exportBuffer, 'delete')) {
            $this->exportBuffer->delete();
        }
    }
}
