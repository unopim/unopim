<?php

use Illuminate\Bus\ChainedBatch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Webkul\DataTransfer\Helpers\Export;
use Webkul\DataTransfer\Helpers\Exporters\AbstractExporter;
use Webkul\DataTransfer\Jobs\Export\Completed;
use Webkul\DataTransfer\Jobs\Export\ExportBatch;
use Webkul\DataTransfer\Jobs\Export\File\JSONFileBuffer;
use Webkul\DataTransfer\Jobs\Export\ResumeExport;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackBatch;
use Webkul\DataTransfer\Services\JobHealth;
use Webkul\DataTransfer\Services\JobLogger;

/**
 * Read the JSON buffer the type exporter of the given helper holds.
 */
function exportBufferOf(Export $helper): JSONFileBuffer
{
    $property = new ReflectionProperty($helper->getTypeExporter(), 'exportBuffer');

    return $property->getValue($helper->getTypeExporter());
}

/**
 * Build an export helper for a fresh copy of the job track.
 */
function freshExportHelper(JobTrack $jobTrack): Export
{
    return resolve(Export::class)
        ->setExport($jobTrack->fresh())
        ->setLogger(JobLogger::make($jobTrack->id));
}

/**
 * Resume the export the way the tracker does and run the queued resume job on a fresh helper.
 */
function resumeExport(JobTrack $jobTrack): Export
{
    freshExportHelper($jobTrack)->resume();

    Bus::assertDispatched(ResumeExport::class);

    $worker = freshExportHelper($jobTrack);

    (new ResumeExport($jobTrack->fresh()))->handle($worker);

    return $worker;
}

beforeEach(function (): void {
    Storage::fake();
    Bus::fake();
    config(['elasticsearch.enabled' => false]);
});

it('keeps the rows buffered before a pause when the export is resumed', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PROCESSING]);

    JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PENDING]);

    $firstRun = freshExportHelper($jobTrack);
    $firstRun->start();

    $buffer = exportBufferOf($firstRun);
    $buffer->write(['sku' => 'exported-before-pause']);

    $firstRun->pause();

    $resumed = resumeExport($jobTrack);

    $resumedBuffer = exportBufferOf($resumed);
    $resumedBuffer->write(['sku' => 'exported-after-resume']);

    expect($resumedBuffer->getFilename())->toBe($buffer->getFilename())
        ->and(iterator_to_array($resumedBuffer, false))->toBe([
            ['sku' => 'exported-before-pause'],
            ['sku' => 'exported-after-resume'],
        ]);

    $resumedBuffer->delete();
});

it('exports the processed batches again when the buffer is gone on resume', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PROCESSING]);

    $processed = JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PROCESSED]);
    $pending = JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PENDING]);

    $firstRun = freshExportHelper($jobTrack);
    $firstRun->start();

    $lostBuffer = exportBufferOf($firstRun)->getFilename();

    $firstRun->pause();

    unlink($lostBuffer);

    $resumed = resumeExport($jobTrack);

    expect(exportBufferOf($resumed)->getFilename())->not->toBe($lostBuffer)
        ->and($processed->fresh()->state)->toBe(Export::STATE_PENDING)
        ->and($pending->fresh()->state)->toBe(Export::STATE_PENDING);

    exportBufferOf($resumed)->delete();
});

it('starts a fresh buffer when the export is started again from scratch', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PROCESSING]);

    JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PENDING]);

    $firstRun = freshExportHelper($jobTrack);
    $firstRun->start();

    $staleBuffer = exportBufferOf($firstRun);
    $staleBuffer->write(['sku' => 'stale-row']);
    $staleFilename = $staleBuffer->getFilename();

    $secondRun = freshExportHelper($jobTrack);
    $secondRun->started();
    $secondRun->start();

    $freshBuffer = exportBufferOf($secondRun);

    expect($freshBuffer->getFilename())->not->toBe($staleFilename)
        ->and(file_exists($staleFilename))->toBeFalse()
        ->and(iterator_to_array($freshBuffer, false))->toBe([]);

    $freshBuffer->delete();
});

it('ignores a stored buffer path that does not belong to the export', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PROCESSING]);

    JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PENDING]);

    $foreign = tempnam(sys_get_temp_dir(), 'not_an_export_buffer_');

    $jobTrack->update(['meta' => array_merge((array) $jobTrack->meta, ['export_buffer' => $foreign])]);

    $helper = freshExportHelper($jobTrack);
    $helper->start();

    $buffer = exportBufferOf($helper);

    expect($buffer->getFilename())->not->toBe($foreign)
        ->and(file_exists($foreign))->toBeTrue();

    @unlink($foreign);
    $buffer->delete();
});

it('fails the export job when an export batch fails', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PROCESSING]);

    $batch = JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PENDING]);

    $buffer = JSONFileBuffer::initialize($jobTrack);
    $bufferFile = $buffer->getFilename();

    (new ExportBatch($batch, '/tmp/export.csv', $jobTrack->id, $buffer))
        ->failed(new RuntimeException('Broken attribute value'));

    $jobTrack->refresh();

    expect(file_exists($bufferFile))->toBeFalse()
        ->and($batch->fresh()->state)->toBe(Export::STATE_FAILED)
        ->and($jobTrack->state)->toBe(Export::STATE_FAILED)
        ->and($jobTrack->errors)->toContain('Broken attribute value')
        ->and($jobTrack->completed_at)->not->toBeNull();
});

it('dispatches the resume to the queue instead of re-exporting in the web request', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PAUSED]);

    freshExportHelper($jobTrack)->resume();

    Bus::assertDispatched(ResumeExport::class);
    Bus::assertNotDispatched(ExportBatch::class);

    expect($jobTrack->fresh()->meta)->not->toHaveKey(JSONFileBuffer::META_KEY);
});

it('remembers only the buffer file name on the export', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PROCESSING]);

    JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PENDING]);

    $helper = freshExportHelper($jobTrack);
    $helper->start();

    $buffer = exportBufferOf($helper);

    expect($jobTrack->fresh()->meta[JSONFileBuffer::META_KEY])->toBe(basename($buffer->getFilename()))
        ->and($jobTrack->fresh()->meta[JSONFileBuffer::META_KEY])->not->toContain(DIRECTORY_SEPARATOR);

    $buffer->delete();
});

it('leaves a batch that is still running out of the resumed run', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PAUSED]);

    $running = JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PROCESSING]);

    $jobTrack->forceFill(['heartbeat_at' => now()])->save();

    $resumed = resumeExport($jobTrack);

    expect($running->fresh()->state)->toBe(Export::STATE_PROCESSING);

    exportBufferOf($resumed)->delete();
});

it('exports a batch again on resume when its worker died', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PAUSED]);

    $abandoned = JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PROCESSING]);

    $jobTrack->forceFill(['heartbeat_at' => app(JobHealth::class)->stalledBefore()->subMinute()])->save();

    $resumed = resumeExport($jobTrack);

    expect($abandoned->fresh()->state)->toBe(Export::STATE_PENDING);

    exportBufferOf($resumed)->delete();
});

it('hands a batch interrupted mid-run back to pending when the export is paused', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PAUSED]);

    $batch = JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PROCESSING]);

    (new ExportBatch($batch->fresh(), '/tmp/export.csv', $jobTrack->id, null))->handle();

    expect($batch->fresh()->state)->toBe(Export::STATE_PENDING);
});

it('skips export batch and completed jobs of a run superseded by a resume', function (): void {
    $jobTrack = JobTrack::factory()->export()->create([
        'state' => Export::STATE_PROCESSING,
        'meta'  => [AbstractExporter::RUN_META_KEY => 'current-run'],
    ]);

    $batch = JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PENDING]);

    $buffer = JSONFileBuffer::initialize($jobTrack);
    $buffer->write(['sku' => 'shared-row']);

    (new ExportBatch($batch->fresh(), '/tmp/export.csv', $jobTrack->id, $buffer, 'stale-run'))->handle();
    (new Completed($jobTrack->fresh(), $jobTrack->id, $buffer, 'stale-run'))->handle();

    expect($batch->fresh()->state)->toBe(Export::STATE_PENDING)
        ->and($jobTrack->fresh()->state)->toBe(Export::STATE_PROCESSING)
        ->and(file_exists($buffer->getFilename()))->toBeTrue()
        ->and(iterator_to_array($buffer, false))->toBe([['sku' => 'shared-row']]);

    $buffer->delete();
});

it('tags the dispatched run on the export', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PROCESSING]);

    JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PENDING]);

    $helper = freshExportHelper($jobTrack);
    $helper->start();

    $runToken = $jobTrack->fresh()->meta[AbstractExporter::RUN_META_KEY] ?? null;

    expect($runToken)->toBeString()->not->toBeEmpty()
        ->and($helper->isSuperseded($runToken))->toBeFalse()
        ->and($helper->isSuperseded('older-run'))->toBeTrue()
        ->and($helper->isSuperseded(null))->toBeFalse();

    Bus::assertChained([ChainedBatch::class, Completed::class]);

    exportBufferOf($helper)->delete();
});

it('waits for batches still running before completing the export', function (): void {
    $jobTrack = JobTrack::factory()->export()->create([
        'state' => Export::STATE_PROCESSING,
        'meta'  => [AbstractExporter::RUN_META_KEY => 'current-run'],
    ]);

    JobTrackBatch::factory()->create(['job_track_id' => $jobTrack->id, 'state' => Export::STATE_PROCESSING]);

    $job = (new Completed($jobTrack->fresh(), $jobTrack->id, null, 'current-run'))->withFakeQueueInteractions();

    $job->handle();

    $job->assertReleased(Completed::RUNNING_BATCH_RECHECK_DELAY);

    expect($jobTrack->fresh()->state)->toBe(Export::STATE_PROCESSING);
});

it('deletes the buffer when the export is cancelled', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PAUSED]);

    $buffer = JSONFileBuffer::initialize($jobTrack);
    $buffer->rememberOn($jobTrack);

    freshExportHelper($jobTrack)->cancel();

    expect(file_exists($buffer->getFilename()))->toBeFalse()
        ->and($jobTrack->fresh()->meta)->not->toHaveKey(JSONFileBuffer::META_KEY);
});

it('deletes the buffer when a stalled export is failed', function (): void {
    $jobTrack = JobTrack::factory()->export()->create(['state' => Export::STATE_PROCESSING]);

    $buffer = JSONFileBuffer::initialize($jobTrack);
    $buffer->rememberOn($jobTrack);

    app(JobHealth::class)->fail($jobTrack->fresh());

    expect(file_exists($buffer->getFilename()))->toBeFalse()
        ->and($jobTrack->fresh()->state)->toBe(Export::STATE_FAILED)
        ->and($jobTrack->fresh()->meta)->not->toHaveKey(JSONFileBuffer::META_KEY);
});

it('reopens an existing buffer without leaving a stray temp file', function (): void {
    $buffer = new JSONFileBuffer;
    $buffer->write(['sku' => 'buffered']);

    $before = glob(sys_get_temp_dir().'/'.JSONFileBuffer::FILE_PREFIX.'*');

    $reopened = JSONFileBuffer::load($buffer->getFilename());

    expect(iterator_to_array($reopened))->toBe([['sku' => 'buffered']])
        ->and(glob(sys_get_temp_dir().'/'.JSONFileBuffer::FILE_PREFIX.'*'))->toBe($before);

    $reopened->delete();
});
