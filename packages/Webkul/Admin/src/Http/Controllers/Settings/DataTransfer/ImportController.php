<?php

namespace Webkul\Admin\Http\Controllers\Settings\DataTransfer;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Mime\MimeTypes;
use Webkul\Admin\DataGrids\Settings\DataTransfer\ImportDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Traits\GatesJobTypes;
use Webkul\Attribute\Rules\ConfinedSwatchPath;
use Webkul\DataTransfer\Contracts\JobInstances as JobInstancesContract;
use Webkul\DataTransfer\Contracts\JobTrack as JobTrackContract;
use Webkul\DataTransfer\Contracts\Validator\JobInstances\JobValidator;
use Webkul\DataTransfer\Enums\JobType;
use Webkul\DataTransfer\Helpers\Export;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Jobs\Import\ImportTrackBatch;
use Webkul\DataTransfer\Repositories\JobInstancesRepository;
use Webkul\DataTransfer\Repositories\JobTrackRepository;
use Webkul\DataTransfer\Services\JobHealth;
use Webkul\User\Services\RoleAccessGuard;

class ImportController extends Controller
{
    use Concerns\DownloadsSampleFile;
    use GatesJobTypes;

    const TYPE = 'import';

    const IMPORTERS = 'importers';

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
        protected RoleAccessGuard $roleAccessGuard,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * @return View
     */
    public function index(): View|JsonResponse
    {
        if (request()->ajax()) {
            return app(ImportDataGrid::class)->toJson();
        }

        return view('admin::settings.data-transfer.imports.index');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        $importerConfig = $this->visibleJobTypes(self::IMPORTERS);

        $acceptedArchiveTypes = $this->allowedArchiveExtensionsLabel();

        return view('admin::settings.data-transfer.imports.create', compact('importerConfig', 'acceptedArchiveTypes'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(): RedirectResponse
    {
        $importerConfig = $this->visibleJobTypes(self::IMPORTERS);

        $importers = array_keys($importerConfig);

        $this->validate(request(), [
            'code'                => ['required', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:job_instances,code'],
            'entity_type'         => 'required|in:'.implode(',', $importers),
        ], ['file.mimes' => trans('core::validation.file-type')]);

        if (! $this->canSaveImportProfile(request()->input('entity_type'))) {
            return $this->unauthorizedProfileResponse();
        }

        Event::dispatch('data_transfer.imports.create.before');

        $data = request()->only([
            'code',
            'entity_type',
            'action',
            'file',
            'validation_strategy',
            'allowed_errors',
            'field_separator',
            'images_directory_path',
            'filters',
        ]);

        $jobValidator = isset($importerConfig[$data['entity_type']]['validator']) ? app($importerConfig[$data['entity_type']]['validator']) : null;

        if ($jobValidator instanceof JobValidator) {
            $jobValidator->validate($data);
        }

        $fileData = [
            'type'                => self::TYPE,
            'action'              => 'append',
            'validation_strategy' => Import::VALIDATION_STRATEGY_SKIP_ERRORS,
        ];

        if (isset($importerConfig[$data['entity_type']]['has_file_options']) && $importerConfig[$data['entity_type']]['has_file_options'] == 'true') {
            $fileData = [
                'file_path' => $this->storeImportFile(),
                'type'      => self::TYPE,
            ];
        }

        $import = $this->jobInstancesRepository->create(
            array_merge(
                $fileData,
                $data
            )
        );

        $this->recordProfileSaver($import, isset($fileData['file_path']));

        Event::dispatch('data_transfer.imports.create.after', $import);

        session()->flash('success', trans('admin::app.settings.data-transfer.imports.create-success'));

        return redirect()->route('admin.settings.data_transfer.imports.import-view', $import->id);
    }

    /**
     * Show the form for editing a new resource.
     */
    public function edit(int $id): View
    {
        $importerConfig = $this->visibleJobTypes(self::IMPORTERS);

        $import = $this->findVisibleJobInstance($id, JobType::IMPORT);

        $acceptedArchiveTypes = $this->allowedArchiveExtensionsLabel();

        return view('admin::settings.data-transfer.imports.edit', compact('import', 'importerConfig', 'acceptedArchiveTypes'));
    }

    /**
     * Update a resource in storage.
     */
    public function update(int $id): RedirectResponse
    {
        $importerConfig = $this->visibleJobTypes(self::IMPORTERS);

        $importers = array_keys($importerConfig);

        $import = $this->findVisibleJobInstance($id, JobType::IMPORT);

        $this->validate(request(), [
            'code'                => ['required'],
            'entity_type'         => 'required|in:'.implode(',', $importers),
        ], ['file.mimes' => trans('core::validation.file-type')]);

        if (! $this->canSaveImportProfile($import->entity_type, request()->input('entity_type'))) {
            return $this->unauthorizedProfileResponse();
        }

        Event::dispatch('data_transfer.imports.update.before');
        $data = array_merge(
            request()->only([
                'entity_type',
                'action',
                'validation_strategy',
                'allowed_errors',
                'field_separator',
                'images_directory_path',
                'file',
                'filters',
            ]),
            [
                'state'                => 'pending',
                'processed_rows_count' => 0,
                'invalid_rows_count'   => 0,
                'errors_count'         => 0,
                'errors'               => null,
                'error_file_path'      => null,
                'started_at'           => null,
                'completed_at'         => null,
                'summary'              => null,
                'type'                 => self::TYPE,
            ]
        );

        $jobValidator = isset($importerConfig[$data['entity_type']]['validator']) ? app($importerConfig[$data['entity_type']]['validator']) : null;
        if ($jobValidator instanceof JobValidator) {
            $jobValidator->validate($data, ['id' => $id]);
        }
        Storage::disk('private')->delete($import->error_file_path ?? '');

        if (request()->file('file') && request()->file('file')->isValid()) {
            Storage::disk('private')->delete($import->file_path);

            $data['file_path'] = $this->storeImportFile();
        }

        $import = $this->jobInstancesRepository->update($data, $import->id);

        $this->recordProfileSaver($import, isset($data['file_path']));

        Event::dispatch('data_transfer.imports.update.after', $import);

        session()->flash('success', trans('admin::app.settings.data-transfer.imports.update-success'));

        return redirect()->route('admin.settings.data_transfer.imports.import-view', $import->id);
    }

    /**
     * Allow role and user import profiles only for admins with full access.
     */
    protected function canSaveImportProfile(?string ...$entityTypes): bool
    {
        if (array_intersect($entityTypes, ['roles', 'role', 'users', 'user']) === []) {
            return true;
        }

        return $this->roleAccessGuard->hasFullAccess(auth()->guard('admin')->user()?->role);
    }

    /**
     * Redirect back with an unauthorized flash error when saving a restricted import profile.
     */
    protected function unauthorizedProfileResponse(): RedirectResponse
    {
        session()->flash('error', trans('admin::app.common.unauthorized'));

        return redirect()->back()->withInput(request()->except('file'));
    }

    /**
     * Store the uploaded import file under a key no other upload can reuse, so its bytes stay tied to the admin who supplied them.
     */
    private function storeImportFile(): string
    {
        return request()->file('file')->storeAs(
            'imports',
            time().'-'.Str::random(16).'-'.request()->file('file')->getClientOriginalName(),
            'private'
        );
    }

    /**
     * Record the admin who saved the profile, and who supplied its file when a new one was uploaded; importers check both admins' access.
     */
    private function recordProfileSaver(JobInstancesContract $import, bool $uploadedFile): void
    {
        $adminId = auth()->guard('admin')->id();

        $import->forceFill([
            'updated_by' => $adminId,
            ...($uploadedFile ? ['file_uploaded_by' => $adminId] : []),
        ])->saveQuietly();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     */
    public function destroy($id): JsonResponse
    {
        $import = $this->findVisibleJobInstance($id, JobType::IMPORT);

        try {
            if (! empty($import->file_path)) {
                Storage::disk('private')->delete($import->file_path);
            }

            if (! empty($import->error_file_path)) {
                Storage::disk('private')->delete($import->error_file_path);
            }

            $this->jobInstancesRepository->delete($id);

            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.delete-success'),
            ]);
        } catch (\Exception $e) {
            report($e);
        }

        return response()->json([
            'message' => trans('admin::app.settings.data-transfer.imports.delete-failed'),
        ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function importView(int $id): View
    {
        if (! bouncer()->hasPermission('data_transfer.imports')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $import = $jobInstance = $this->findVisibleJobInstance($id, JobType::IMPORT);

        $import->unsetRelations();

        return view('admin::settings.data-transfer.imports.import', compact('import'));
    }

    /**
     * importNow function dispatch the job asynchronously
     */
    public function importNow(int $id): RedirectResponse
    {
        $jobTrackInstance = null;

        $import = $this->findVisibleJobInstance($id, JobType::IMPORT);

        try {
            $requiresFile = (bool) config(self::IMPORTERS.'.'.$import->entity_type.'.has_file_options', false);

            if ($requiresFile && empty($import->file_path)) {
                return redirect()
                    ->route('admin.settings.data_transfer.imports.import-view', $import->id)
                    ->with('error', trans('admin::app.settings.data-transfer.imports.rerun-no-file'));
            }

            $userId = auth()->guard('admin')->user()->id;

            Event::dispatch('data_transfer.imports.import.now.before', $import);

            $jobTrackInstance = $this->jobTrackRepository->create([
                'type'                  => 'import',
                'state'                 => Import::STATE_PENDING,
                'validation_strategy'   => $import->validation_strategy,
                'allowed_errors'        => $import->allowed_errors,
                'field_separator'       => $import->field_separator,
                'file_path'             => $import->file_path,
                'images_directory_path' => $import->images_directory_path,
                'meta'                  => $import->toArray(),
                'job_instances_id'      => $import->id,
                'user_id'               => $userId,
                'created_at'            => now(),
                'updated_at'            => now(),
                'action'                => $import->action,
            ]);

            ImportTrackBatch::dispatch($jobTrackInstance);

            return redirect()->route('admin.settings.data_transfer.tracker.view', $jobTrackInstance->id);
        } catch (\Throwable $e) {
            Log::error('Import failed for job instance '.$id.': '.$e->getMessage());

            $batchId = $jobTrackInstance?->id ?? $id;

            return redirect()->route('admin.settings.data_transfer.tracker.view', $batchId)
                ->with('error', trans('admin::app.settings.data-transfer.imports.import-start-fail'));
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function validateImport(int $id): JsonResponse
    {
        if (! bouncer()->hasPermission('data_transfer.imports.execute')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $import = $this->findVisibleJobTrack($id, JobType::IMPORT);

        $isValid = $this->importHelper
            ->setImport($import)
            ->validate();

        return new JsonResponse([
            'is_valid' => $isValid,
            'import'   => $this->importHelper->getImport()->unsetRelations(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function start(int $id): JsonResponse
    {
        if (! bouncer()->hasPermission('data_transfer.imports.execute')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $import = $this->findVisibleJobTrack($id, JobType::IMPORT);

        if (! $import->processed_rows_count) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.nothing-to-import'),
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        $this->importHelper->setImport($import);

        if (! $this->importHelper->isValid()) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.not-valid'),
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        /**
         * Set the import state to processing
         */
        if ($import->state == Import::STATE_VALIDATED) {
            $this->importHelper->started();
        }

        /**
         * Get the first pending batch to import
         */
        $importBatch = $import->batches->where('state', Import::STATE_PENDING)->first();

        if ($importBatch) {
            /**
             * Start the import process
             */
            try {
                $this->importHelper->start();
            } catch (\Exception $e) {
                return new JsonResponse([
                    'message' => $e->getMessage(),
                ], JsonResponse::HTTP_BAD_REQUEST);
            }
        } else {
            if ($this->importHelper->isLinkingRequired()) {
                $this->importHelper->linking();
            } elseif ($this->importHelper->isIndexingRequired()) {
                $this->importHelper->indexing();
            } else {
                $this->importHelper->completed();
            }
        }

        return new JsonResponse([
            'stats'  => $this->importHelper->stats(Import::STATE_PROCESSED),
            'import' => $this->importHelper->getImport()->unsetRelations(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function link(int $id): JsonResponse
    {
        if (! bouncer()->hasPermission('data_transfer.imports.execute')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $import = $this->findVisibleJobTrack($id, JobType::IMPORT);

        if (! $import->processed_rows_count) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.nothing-to-import'),
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        $this->importHelper->setImport($import);

        if (! $this->importHelper->isValid()) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.not-valid'),
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        /**
         * Set the import state to linking
         */
        if ($import->state == Import::STATE_PROCESSED) {
            $this->importHelper->linking();
        }

        /**
         * Get the first processing batch to link
         */
        $importBatch = $import->batches->where('state', Import::STATE_PROCESSED)->first();

        /**
         * Set the import state to linking/completed
         */
        if ($importBatch) {
            /**
             * Start the resource linking process
             */
            try {
                $this->importHelper->link($importBatch);
            } catch (\Exception $e) {
                return new JsonResponse([
                    'message' => $e->getMessage(),
                ], JsonResponse::HTTP_BAD_REQUEST);
            }
        } else {
            if ($this->importHelper->isIndexingRequired()) {
                $this->importHelper->indexing();
            } else {
                $this->importHelper->completed();
            }
        }

        return new JsonResponse([
            'stats'  => $this->importHelper->stats(Import::STATE_LINKED),
            'import' => $this->importHelper->getImport()->unsetRelations(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function indexData(int $id): JsonResponse
    {
        if (! bouncer()->hasPermission('data_transfer.imports.execute')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $import = $this->findVisibleJobTrack($id, JobType::IMPORT);

        if (! $import->processed_rows_count) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.nothing-to-import'),
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        $this->importHelper->setImport($import);

        if (! $this->importHelper->isValid()) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.not-valid'),
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        /**
         * Set the import state to linking
         */
        if ($import->state == Import::STATE_LINKED) {
            $this->importHelper->indexing();
        }

        /**
         * Get the first processing batch to link
         */
        $importBatch = $import->batches->where('state', Import::STATE_LINKED)->first();

        /**
         * Set the import state to linking/completed
         */
        if ($importBatch) {
            /**
             * Start the resource linking process
             */
            try {
                $this->importHelper->index($importBatch);
            } catch (\Exception $e) {
                return new JsonResponse([
                    'message' => $e->getMessage(),
                ], JsonResponse::HTTP_BAD_REQUEST);
            }
        } else {
            /**
             * Set the import state to completed
             */
            $this->importHelper->completed();
        }

        return new JsonResponse([
            'stats'  => $this->importHelper->stats(Import::STATE_INDEXED),
            'import' => $this->importHelper->getImport()->unsetRelations(),
        ]);
    }

    /**
     * Authorize control of a running job against the permission of its own type, since this
     * controller serves import, export and system job tracks alike.
     */
    protected function authorizeJobControl(JobTrackContract $jobTrack): JobType
    {
        $jobType = JobType::fromTrack($jobTrack);

        if (! bouncer()->hasPermission($jobType->executePermission())) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        return $jobType;
    }

    /**
     * Pause a running import job
     */
    public function pause(int $id): JsonResponse
    {
        $jobTrack = $this->findVisibleJobTrack($id);

        $jobType = $this->authorizeJobControl($jobTrack);

        if ($jobType->isExport()) {
            $this->exportHelper->setExport($jobTrack)->pause();
        } else {
            $this->importHelper->setImport($jobTrack)->pause();
        }

        return new JsonResponse([
            'message' => $jobType->trackerMessage('paused'),
        ]);
    }

    /**
     * Resume a paused import/export job
     */
    public function resume(int $id): JsonResponse
    {
        $jobTrack = $this->findVisibleJobTrack($id);

        $jobType = $this->authorizeJobControl($jobTrack);

        if ($jobType->isExport()) {
            $this->exportHelper->setExport($jobTrack)->resume();
        } else {
            $this->importHelper->setImport($jobTrack)->resume();
        }

        return new JsonResponse([
            'message' => $jobType->trackerMessage('resumed'),
        ]);
    }

    /**
     * Cancel a running or paused import/export job
     */
    public function cancel(int $id): JsonResponse
    {
        $jobTrack = $this->findVisibleJobTrack($id);

        $jobType = $this->authorizeJobControl($jobTrack);

        if ($jobType->isExport()) {
            $this->exportHelper->setExport($jobTrack)->cancel();
        } else {
            $this->importHelper->setImport($jobTrack)->cancel();
        }

        return new JsonResponse([
            'message' => $jobType->trackerMessage('cancelled'),
        ]);
    }

    /**
     * Returns import stats
     */
    public function stats(int $id, $state = Import::STATE_PROCESSED): JsonResponse
    {
        if (! bouncer()->hasPermission('data_transfer.job_tracker')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $import = $this->findVisibleJobTrack($id);

        // The scheduled reaper is the safety net; failing it here too stops the
        // tracker polling a dead job for up to a scheduler tick.
        if ($this->jobHealth->isStalled($import)) {
            $this->jobHealth->fail($import);

            $import->refresh();
        }

        $jobInstance = $import->meta;
        $summary = $this->normalizeSummary($import->summary);

        if (JobType::fromTrack($import)->isExport()) {
            $isValid = $this->exportHelper->setExport($import)->isValid();
            $stats = $this->exportHelper->stats($state);
            $jobTrack = $this->exportHelper->getExport()->unsetRelations();
        } else {
            $isValid = $this->importHelper->setImport($import)->isValid();
            $stats = $this->importHelper->stats($state);
            $jobTrack = $this->importHelper->getImport()->unsetRelations();
        }

        return new JsonResponse([
            'isValid'     => $isValid,
            'stats'       => $stats,
            'import'      => $jobTrack,
            'jobInstance' => $jobInstance,
            'summary'     => $summary,
        ]);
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

        return $summaryData;
    }

    /**
     * Download the sample file shipped for an importer type
     */
    public function downloadSample(?string $type = null, ?string $key = null): BinaryFileResponse
    {
        return $this->downloadSampleFile(self::IMPORTERS, $type, $key);
    }

    /**
     * Download the sample images archive shipped for a type
     */
    public function downloadSampleImagesZip(?string $type = null, ?string $key = null): BinaryFileResponse
    {
        return $this->downloadSampleFile(self::IMPORTERS, $type, $key, images: true);
    }

    /**
     * Download the uploaded import source file, which needs the import execute permission like the tracker download.
     */
    public function download(int $id)
    {
        if (! bouncer()->hasPermission('data_transfer.imports.execute')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $import = $this->findVisibleJobInstance($id, JobType::IMPORT);

        return Storage::disk('private')->download($import->file_path);
    }

    /**
     * Download the import error report, which repeats the uploaded rows and so needs the import execute permission.
     */
    public function downloadErrorReport(int $id)
    {
        if (! bouncer()->hasPermission('data_transfer.imports.execute')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $import = $this->findVisibleJobTrack($id, JobType::IMPORT);

        return Storage::disk('private')->download($import->error_file_path);
    }

    /**
     * Upload a zip of images, extract it into storage/app/public, and return the relative path.
     */
    public function uploadImagesZip(): JsonResponse
    {
        $this->validate(request(), [
            'images_zip' => 'required|file|mimes:zip|max:'.$this->maxUploadKilobytes(),
        ], [
            'images_zip.max' => trans('admin::app.settings.data-transfer.imports.zip-exceeds-server-limit', [
                'limit' => $this->maxUploadKilobytes(),
            ]),
        ]);

        $file = request()->file('images_zip');

        // Build a human-readable folder name from the zip filename
        $baseName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '-', $baseName);
        $folderName = 'import-images/'.rtrim(substr($safeName, 0, 180), '-').'-'.Str::random(20);

        $zip = new \ZipArchive;

        if ($zip->open($file->getPathname()) !== true) {
            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.invalid-zip'),
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $rejection = $this->archiveRejectionReason($zip);

        if ($rejection !== null) {
            $zip->close();

            return new JsonResponse([
                'message' => trans('admin::app.settings.data-transfer.imports.'.$rejection['key'], $rejection['replace']),
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $extractPath = Storage::disk('public')->path($folderName);

        if (! is_dir($extractPath)) {
            mkdir($extractPath, 0755, true);
        }

        $extraction = $this->extractMediaEntries($zip, $extractPath);
        $zip->close();

        return new JsonResponse([
            'path'            => $folderName,
            'files_count'     => $extraction['extracted'],
            'skipped_files'   => $extraction['skipped'],
            'skipped_count'   => $extraction['skipped_count'],
            'zip_name'        => $file->getClientOriginalName(),
            'extracted_label' => $this->zipExtractedCountLabel($extraction['extracted']),
            'skipped_label'   => $extraction['skipped_count'] > 0
                ? trans('admin::app.settings.data-transfer.imports.create.zip-files-skipped', [
                    'skipped' => $this->zipSkippedCountLabel($extraction['skipped_count']),
                ])
                : null,
            'message'         => $this->zipUploadMessage($extraction),
        ]);
    }

    protected function zipUploadMessage(array $extraction): string
    {
        if ($extraction['skipped_count'] === 0) {
            return trans('admin::app.settings.data-transfer.imports.zip-upload-success');
        }

        return trans('admin::app.settings.data-transfer.imports.zip-upload-partial', [
            'extracted' => $this->zipExtractedCountLabel($extraction['extracted']),
            'skipped'   => $this->zipSkippedCountLabel($extraction['skipped_count']),
        ]);
    }

    protected function zipExtractedCountLabel(int $count): string
    {
        return trans_choice('admin::app.settings.data-transfer.imports.zip-extracted-count', $count, ['count' => $count]);
    }

    protected function zipSkippedCountLabel(int $count): string
    {
        return trans_choice('admin::app.settings.data-transfer.imports.zip-skipped-count', $count, ['count' => $count]);
    }

    protected function allowedArchiveExtensions(): array
    {
        return array_map(strtolower(...), (array) config('image_import.allowed_extensions', []));
    }

    protected function allowedArchiveExtensionsLabel(): string
    {
        return strtoupper(implode(', ', $this->allowedArchiveExtensions()));
    }

    protected function isArchiveMetadataEntry(string $entryName): bool
    {
        $normalizedPath = str_replace('\\', '/', $entryName);
        $baseName = basename($normalizedPath);

        return str_starts_with($normalizedPath, '__MACOSX/')
            || str_starts_with($baseName, '._')
            || in_array($baseName, ['.DS_Store', 'Thumbs.db', 'desktop.ini'], true);
    }

    protected function contentMatchesExtension(string $extension, string $mimeType): bool
    {
        if (in_array($extension, MimeTypes::getDefault()->getExtensions($mimeType), true)) {
            return true;
        }

        $fallbackMimeTypes = (array) config('image_import.extension_mime_fallbacks.'.$extension, []);

        return in_array($mimeType, $fallbackMimeTypes, true);
    }

    /**
     * Safely extract only genuine image, document and audio entries from an uploaded ZIP
     * into the target directory. Disallowed extensions, spoofed content, and nested
     * paths (zip-slip) are rejected so no script/executable file reaches the web root.
     */
    protected function extractMediaEntries(\ZipArchive $zip, string $extractPath): array
    {
        $maxTotalSize = (int) config('image_import.max_total_size', 500 * 1024 * 1024);
        $maxReportedSkipped = (int) config('image_import.max_reported_skipped', 50);
        $allowedExtensions = $this->allowedArchiveExtensions();

        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        $canUploadSwatches = bouncer()->hasPermission('catalog.attributes.edit');

        $extractedCount = 0;
        $totalExtractedBytes = 0;
        $skippedEntries = [];
        $skippedCount = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entryName = $zip->getNameIndex($index);

            if ($entryName === false || str_ends_with($entryName, '/') || $this->isArchiveMetadataEntry($entryName)) {
                continue;
            }

            $remainingBytes = $maxTotalSize > 0 ? $maxTotalSize - $totalExtractedBytes : null;

            $relative = $this->mediaEntryPath($entryName);
            $isSwatch = str_starts_with($relative, ConfinedSwatchPath::DIRECTORY.'/');
            $writtenBytes = $isSwatch && ! $canUploadSwatches
                ? null
                : $this->extractMediaEntry($zip, $entryName, $extractPath, $fileInfo, $remainingBytes, $allowedExtensions);

            if ($writtenBytes === null) {
                $skippedCount++;

                if (count($skippedEntries) < $maxReportedSkipped) {
                    $skippedEntries[] = $entryName;
                }

                continue;
            }

            $extractedCount++;
            $totalExtractedBytes += $writtenBytes;
        }

        return [
            'extracted'     => $extractedCount,
            'skipped'       => $skippedEntries,
            'skipped_count' => $skippedCount,
        ];
    }

    /**
     * Use the same relative path for swatch permissions and extraction, preserving dot-prefixed names.
     */
    private function mediaEntryPath(string $entryName): string
    {
        return preg_replace('#^(?:\.?/)+#', '', str_replace('\\', '/', $entryName));
    }

    protected function extractMediaEntry(\ZipArchive $zip, string $entryName, string $extractPath, \finfo $fileInfo, ?int $remainingBytes, array $allowedExtensions): ?int
    {
        $maxEntrySize = (int) config('image_import.max_entry_size', 15 * 1024 * 1024);

        $relativePath = $this->mediaEntryPath($entryName);

        if ($relativePath === '' || str_contains($relativePath, '../')) {
            return null;
        }

        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));

        if (! in_array($extension, $allowedExtensions, true)) {
            return null;
        }

        $stat = $zip->statName($entryName);

        if ($stat === false || ($maxEntrySize > 0 && $stat['size'] > $maxEntrySize)) {
            return null;
        }

        $stream = $zip->getStream($entryName);

        if ($stream === false) {
            return null;
        }

        $contents = $maxEntrySize > 0
            ? stream_get_contents($stream, $maxEntrySize + 1)
            : stream_get_contents($stream);

        fclose($stream);

        if ($contents === false) {
            return null;
        }

        $actualSize = strlen($contents);

        $mimeType = (string) $fileInfo->buffer($contents);

        if (
            ($maxEntrySize > 0 && $actualSize > $maxEntrySize)
            || ($remainingBytes !== null && $actualSize > $remainingBytes)
            || ! $this->contentMatchesExtension($extension, $mimeType)
        ) {
            return null;
        }

        $targetPath = $extractPath.DIRECTORY_SEPARATOR.$relativePath;

        $targetDir = dirname($targetPath);

        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $realBase = realpath($extractPath);
        $realDir = realpath($targetDir);

        if ($realBase === false || $realDir === false || ! str_starts_with($realDir.DIRECTORY_SEPARATOR, $realBase.DIRECTORY_SEPARATOR)) {
            return null;
        }

        file_put_contents($targetPath, $contents);

        return $actualSize;
    }

    protected function archiveRejectionReason(\ZipArchive $zip): ?array
    {
        $maxEntries = (int) config('image_import.max_entries', 10000);
        $maxTotalSize = (int) config('image_import.max_total_size', 500 * 1024 * 1024);
        $maxCompressionRatio = (float) config('image_import.max_compression_ratio', 100);

        if ($maxEntries > 0 && $zip->numFiles > $maxEntries) {
            return [
                'key'     => 'zip-too-many-entries',
                'replace' => ['count' => $zip->numFiles, 'limit' => $maxEntries],
            ];
        }

        $totalSize = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);

            if ($stat === false) {
                return ['key' => 'invalid-zip', 'replace' => []];
            }

            $size = (int) ($stat['size'] ?? 0);
            $compressedSize = (int) ($stat['comp_size'] ?? 0);
            $totalSize += $size;

            if ($maxTotalSize > 0 && $totalSize > $maxTotalSize) {
                return [
                    'key'     => 'zip-contents-too-large',
                    'replace' => ['limit' => (int) round($maxTotalSize / 1048576)],
                ];
            }

            if (
                $maxCompressionRatio > 0
                && $size > 0
                && ($compressedSize === 0 || ($size / $compressedSize) > $maxCompressionRatio)
            ) {
                return [
                    'key'     => 'zip-compression-suspicious',
                    'replace' => ['entry' => (string) ($stat['name'] ?? '')],
                ];
            }
        }

        return null;
    }

    protected function maxUploadKilobytes(): int
    {
        $limits = array_filter([
            $this->iniSizeInBytes((string) ini_get('upload_max_filesize')),
            $this->iniSizeInBytes((string) ini_get('post_max_size')),
        ]);

        $configured = (int) config('image_import.max_upload_kilobytes', 102400);

        return $limits === [] ? $configured : min($configured, intdiv(min($limits), 1024));
    }

    protected function iniSizeInBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g'     => $number * 1024 ** 3,
            'm'     => $number * 1024 ** 2,
            'k'     => $number * 1024,
            default => $number,
        };
    }
}
