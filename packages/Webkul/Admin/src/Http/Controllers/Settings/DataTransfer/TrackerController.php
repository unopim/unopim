<?php

namespace Webkul\Admin\Http\Controllers\Settings\DataTransfer;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use League\Flysystem\PathTraversalDetected;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Admin\DataGrids\Settings\DataTransfer\JobTrackerGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Traits\GatesJobTypes;
use Webkul\DataTransfer\Contracts\JobTrack as JobTrackContract;
use Webkul\DataTransfer\Enums\JobType;
use Webkul\DataTransfer\Helpers\Export;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Repositories\JobInstancesRepository;
use Webkul\DataTransfer\Repositories\JobTrackRepository;
use Webkul\DataTransfer\Services\JobHealth;
use Webkul\DataTransfer\Services\JobLogger;
use ZipArchive;

class TrackerController extends Controller
{
    use GatesJobTypes;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected JobInstancesRepository $jobInstancesRepository,
        protected JobTrackRepository $jobTrackRepository,
        protected Import $importHelper,
        protected Export $exportHelper,
        protected JobHealth $jobHealth,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * @return View
     */
    public function index(): View|JsonResponse
    {
        if (request()->ajax()) {
            return app(JobTrackerGrid::class)->toJson();
        }

        return view('admin::settings.data-transfer.tracker.index');
    }

    /**
     * Display a listing of the resource.
     */
    public function view($batchId = null): View
    {
        if (! bouncer()->hasPermission('data_transfer.job_tracker')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $import = $this->findVisibleJobTrack($batchId);

        if ($this->jobHealth->isStalled($import)) {
            $this->jobHealth->fail($import);

            $import->refresh();
        }

        $jobInstance = $import->meta;
        $summary = $this->normalizeSummary($import->summary);

        $batchState = $this->mapJobStateToBatchState($import->state);

        $jobType = JobType::fromTrack($import);

        if ($jobType->isExport()) {
            $isValid = $this->exportHelper->setExport($import)->isValid();
            $stats = $this->exportHelper->stats($batchState);
        } else {
            $isValid = $this->importHelper->setImport($import)->isValid();
            $stats = $this->importHelper->stats($batchState);
        }

        $messages = $jobType->trackerMessages();

        $view = $jobType->isExport()
            ? 'admin::settings.data-transfer.tracker.export'
            : 'admin::settings.data-transfer.tracker.import';

        return view($view, compact(
            'import',
            'isValid',
            'stats',
            'jobInstance',
            'summary',
            'jobType',
            'messages',
        ));
    }

    /**
     * Map job track state to the corresponding batch state for stats queries.
     */
    private function mapJobStateToBatchState(string $jobState): string
    {
        return match ($jobState) {
            'processing', 'processed'  => 'processed',
            'linking', 'linked'        => 'linked',
            'indexing', 'indexed'      => 'indexed',
            'completed'                => 'processed',
            default                    => $jobState,
        };
    }

    /**
     * Normalizes the summary data by translating keys and handling null values.
     *
     * @param  array|null  $summary  The summary data to be normalized.
     * @return array The normalized summary data.
     */
    private function normalizeSummary($summary)
    {
        $summaryData = [];

        foreach (($summary ?? []) as $key => $value) {
            $summaryData[trans(sprintf('admin::app.settings.data-transfer.tracker.summary.%s', $key))] = $value ?? 0;
        }

        // Return the normalized summary data
        return $summaryData;
    }

    /**
     * Download the file a job wrote, or an archive of its folder.
     *
     * The public disk is still checked because jobs tracked by earlier releases stored their files there.
     * A tracked path that climbs out of the disk root (e.g. "../../.env") is reported by Flysystem as a
     * path-traversal attempt rather than a missing file, so it is treated the same as "not found" below.
     */
    public function download(int $id): StreamedResponse|BinaryFileResponse|JsonResponse
    {
        if (! bouncer()->hasPermission('data_transfer.job_tracker')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $jobTrack = $this->findVisibleJobTrack($id);

        $this->abortIfDownloadForbidden($jobTrack);

        try {
            foreach (filled($jobTrack->file_path) ? ['private', 'public'] : [] as $diskName) {
                $disk = Storage::disk($diskName);

                if ($disk->fileExists($jobTrack->file_path)) {
                    return $disk->download($jobTrack->file_path);
                }
            }
        } catch (PathTraversalDetected) {
            abort(404);
        }

        return $this->archiveJobFiles($jobTrack);
    }

    /**
     * Download archive.
     *
     * Reads from the private disk the exporters write to, and refuses an empty export up front:
     * a zip with no entries is never written to disk, so the download would fail on a missing file.
     */
    public function downloadArchive(int $id): BinaryFileResponse|JsonResponse
    {
        if (! bouncer()->hasPermission('data_transfer.job_tracker')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $jobTrack = $this->findVisibleJobTrack($id);

        $this->abortIfDownloadForbidden($jobTrack);

        return $this->archiveJobFiles($jobTrack);
    }

    /**
     * Exported files and uploaded import sources both hold catalogue data, so downloading them needs the
     * execute permission of the job type, not only tracker access.
     */
    protected function abortIfDownloadForbidden(JobTrackContract $jobTrack): void
    {
        foreach (JobType::downloadPermissions($jobTrack) as $permission) {
            if (! bouncer()->hasPermission($permission)) {
                abort(403, trans('admin::app.common.unauthorized'));
            }
        }
    }

    /**
     * Zip everything a job wrote and stream it back.
     *
     * The public disk is checked too: a 2.x media export tracked a folder, not a single
     * file, so it never matched download()'s fileExists() fallback and stayed stuck on
     * the public disk with no way to archive it.
     */
    protected function archiveJobFiles(JobTrackContract $jobTrack): BinaryFileResponse|JsonResponse
    {
        $folderPath = trim((string) $jobTrack->file_path, " \t\n\r\0\x0B/");

        if ($folderPath === '') {
            abort(404, trans('admin::app.settings.data-transfer.tracker.nothing-to-archive'));
        }

        $zip = new ZipArchive;

        // Slug the parts and basename the result so a job code containing "../"
        // can never escape the temp directory (arbitrary file write). The archive
        // is built in a private temp path, not the web-served public/ directory.
        $zipFileName = basename(sprintf(
            '%s-%s.zip',
            Str::slug((string) $jobTrack->jobInstance->code),
            Str::slug((string) $jobTrack->jobInstance->entity_type)
        ));

        $zipFilePath = storage_path('app/tmp/'.$zipFileName);

        if (! is_dir(dirname($zipFilePath))) {
            mkdir(dirname($zipFilePath), 0755, true);
        }

        $disk = null;
        $files = [];

        try {
            foreach (['private', 'public'] as $diskName) {
                $candidate = Storage::disk($diskName);
                $candidateFiles = $candidate->allFiles($folderPath);

                if ($candidateFiles !== []) {
                    $disk = $candidate;
                    $files = $candidateFiles;

                    break;
                }
            }
        } catch (PathTraversalDetected) {
            abort(404, trans('admin::app.settings.data-transfer.tracker.nothing-to-archive'));
        }

        if ($disk === null) {
            abort(404, trans('admin::app.settings.data-transfer.tracker.nothing-to-archive'));
        }

        if ($zip->open($zipFilePath, ZipArchive::CREATE) === true) {
            $directories = $disk->allDirectories($folderPath);

            foreach ($files as $file) {
                $relativePath = str_replace($folderPath.'/', '', $file);
                $zip->addFile($disk->path($file), $relativePath);
            }

            foreach ($directories as $directory) {
                $relativePath = str_replace($folderPath.'/', '', $directory);
                $zip->addEmptyDir($relativePath);
            }

            $zip->close();

            return response()->download($zipFilePath)->deleteFileAfterSend(true);
        }

        return response()->json([
            'message' => trans('admin::app.settings.data-transfer.tracker.zip-failed'),
        ], 500);
    }

    /**
     * Download the job log, which names imported rows and so needs the same permissions as the job files.
     */
    public function downloadLogFile(int $id)
    {
        if (! bouncer()->hasPermission('data_transfer.job_tracker')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $this->abortIfDownloadForbidden($this->findVisibleJobTrack($id));

        $path = JobLogger::getJobLogPath($id);

        $path = storage_path($path);

        if (! file_exists($path)) {
            abort(404);
        }

        return response()->download($path);
    }
}
