<?php

namespace Webkul\DataTransfer\Helpers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Psr\Log\LoggerInterface;
use Webkul\DataTransfer\Contracts\JobTrack as JobTrackContract;
use Webkul\DataTransfer\Contracts\JobTrackBatch as JobTrackBatchContract;
use Webkul\DataTransfer\Helpers\Concerns\TracksJobHeartbeat;
use Webkul\DataTransfer\Helpers\Formatters\EscapeFormulaOperators;
use Webkul\DataTransfer\Helpers\Importers\AbstractImporter;
use Webkul\DataTransfer\Helpers\Sources\AbstractSource;
use Webkul\DataTransfer\Helpers\Sources\CSV as CSVSource;
use Webkul\DataTransfer\Helpers\Sources\Excel as ExcelSource;
use Webkul\DataTransfer\Repositories\JobTrackBatchRepository;
use Webkul\DataTransfer\Repositories\JobTrackRepository;
use Webkul\DataTransfer\Services\JobLogger;

class Import
{
    use TracksJobHeartbeat;

    /**
     * Summary of an import whose batches created, updated and deleted nothing.
     */
    protected const EMPTY_SUMMARY = ['created' => 0, 'updated' => 0, 'deleted' => 0];

    /**
     * Import state for pending import
     */
    public const STATE_PENDING = 'pending';

    /**
     * Import state for validation in progress
     */
    public const STATE_VALIDATING = 'validating';

    /**
     * Import state for validated import
     */
    public const STATE_VALIDATED = 'validated';

    /**
     * Import state for processing import
     */
    public const STATE_PROCESSING = 'processing';

    /**
     * Import state for processed import
     */
    public const STATE_PROCESSED = 'processed';

    /**
     * Import state for linking import
     */
    public const STATE_LINKING = 'linking';

    /**
     * Import state for linked import
     */
    public const STATE_LINKED = 'linked';

    /**
     * Import state for indexing import
     */
    public const STATE_INDEXING = 'indexing';

    /**
     * Import state for indexed import
     */
    public const STATE_INDEXED = 'indexed';

    /**
     * Import state for completed import
     */
    public const STATE_COMPLETED = 'completed';

    /**
     * Import state for paused import
     */
    public const STATE_PAUSED = 'paused';

    /**
     * Import state for cancelled import
     */
    public const STATE_CANCELLED = 'cancelled';

    /**
     * Import state for failed import
     */
    public const STATE_FAILED = 'failed';

    /**
     * Validation strategy for skipping the error during the import process
     */
    public const VALIDATION_STRATEGY_SKIP_ERRORS = 'skip-errors';

    /**
     * Validation strategy for stopping the import process on error
     */
    public const VALIDATION_STRATEGY_STOP_ON_ERROR = 'stop-on-errors';

    /**
     * Action constant for updating/creating for the resource
     */
    public const ACTION_APPEND = 'append';

    /**
     * Action constant for deleting the resource
     */
    public const ACTION_DELETE = 'delete';

    /**
     * JobTrackContract instance.
     */
    protected JobTrackContract $import;

    /**
     * Error helper instance.
     *
     * @var Error
     */
    protected $typeImporter;

    /**
     * For job specific log file
     */
    protected $jobLogger;

    /**
     * Create a new helper instance.
     */
    public function __construct(
        protected JobTrackRepository $jobTrackRepository,
        protected JobTrackBatchRepository $jobTrackBatchRepository,
        protected Error $errorHelper
    ) {}

    /**
     * Set import instance.
     */
    public function setImport(JobTrackContract $import): self
    {
        $this->import = $import;

        return $this;
    }

    /**
     * Set logger instance
     */
    public function setLogger(LoggerInterface $logger): self
    {
        $this->jobLogger = $logger;

        return $this;
    }

    /**
     * Get logger instance for this job
     */
    public function getLogger(): LoggerInterface
    {
        return $this->jobLogger ??= JobLogger::make($this->import->id);
    }

    /**
     * Returns import instance.
     */
    public function getImport(): JobTrackContract
    {
        return $this->import;
    }

    /**
     * Returns error helper instance.
     */
    public function getErrorHelper(): Error
    {
        return $this->errorHelper;
    }

    /**
     * Returns source helper instance.
     */
    public function getSource(): ?AbstractSource
    {
        $source = null;
        if (Str::contains($this->import->file_path, '.csv')) {
            $source = new CSVSource(
                $this->import->file_path,
                $this->import->field_separator,
                ($this->import->meta['filters']['rfc4180_file'] ?? null) === $this->import->file_path ? '' : '\\',
            );
        } elseif (Str::contains($this->import->file_path, '.xlsx') || Str::contains($this->import->file_path, '.xls')) {
            $source = new ExcelSource(filePath: $this->import->file_path);
        }

        return $source;
    }

    public function stateUpdate($state = self::STATE_VALIDATED, array $additionalData = []): Import
    {
        $import = $this->jobTrackRepository->update(array_merge([
            'state' => $state,
        ], $additionalData), $this->import->id);

        $this->setImport($import);

        $this->heartbeat(force: true);

        return $this;
    }

    /**
     * Note in the job log from which row trailing rows were ignored.
     */
    protected function logIgnoredTrailingRows(AbstractSource $source): void
    {
        $fromRow = $source->getIgnoredTrailingRowsFrom();

        if ($fromRow === null) {
            return;
        }

        $this->getLogger()->warning(trans('data_transfer::app.job.trailing-rows-ignored', [
            'row'     => $fromRow,
            'columns' => implode(', ', $source->getRequiredColumns()),
        ]));
    }

    protected function getHeartbeatTrack(): mixed
    {
        return $this->import ?? null;
    }

    /**
     * Validates import and returns validation result
     */
    public function validate(): Import
    {
        $state = self::STATE_VALIDATED;

        try {
            $entityType = $this->pinnedEntityType();

            if (config('importers.'.$entityType.'.has_file_options')) {
                $source = $this->getSource();

                if (! $source) {
                    throw new \RuntimeException('The import source file is missing or unreadable, so this job cannot be validated.');
                }

                $source->setProgressCallback($this->heartbeat(...));

                $this->getTypeImporter()->setSource($source)->validateData();

                $this->logIgnoredTrailingRows($source);
            } else {
                $this->getTypeImporter()->validateData();
            }
        } catch (\Throwable $e) {
            $state = self::STATE_FAILED;
            $this->errorHelper->addError(
                AbstractImporter::ERROR_CODE_SYSTEM_EXCEPTION,
                null,
                null,
                $e->getMessage()
            );
        }

        $updatedData = [
            'state'                => $state,
            'processed_rows_count' => $this->getProcessedRowsCount(),
            'invalid_rows_count'   => $this->errorHelper->getInvalidRowsCount(),
            'errors_count'         => $this->errorHelper->getErrorsCount(),
            'errors'               => $this->getFormattedErrors(),
            'error_file_path'      => $this->uploadErrorReport(),
        ];

        if ($this->getProcessedRowsCount() === 0 && $this->getFormattedErrors() === []) {
            $updatedData['state'] = self::STATE_COMPLETED;
            $updatedData['summary'] = self::EMPTY_SUMMARY;
            $updatedData['completed_at'] = now();
        }

        $import = $this->jobTrackRepository->update($updatedData, $this->import->id);

        $this->setImport($import);

        if ($state === self::STATE_FAILED) {
            Event::dispatch('data_transfer.import.validate.state_failed', $import);
        }

        return $this;
    }

    /**
     * Starts import process
     */
    public function isValid(): bool
    {
        if ($this->isErrorLimitExceeded()) {
            return false;
        }

        return $this->import->processed_rows_count > $this->import->invalid_rows_count;
    }

    /**
     * Check if error limit has been exceeded
     */
    public function isErrorLimitExceeded(): bool
    {
        return $this->import->validation_strategy == self::VALIDATION_STRATEGY_STOP_ON_ERROR
        && $this->import->errors_count > $this->import->allowed_errors;
    }

    /**
     * Starts import process
     */
    public function start(?JobTrackBatchContract $importBatch = null, ?string $queue = null): bool
    {
        DB::beginTransaction();

        try {
            $typeImporter = $this->getTypeImporter();
            $typeImporter->queue = $queue;
            $typeImporter->importData($importBatch);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            throw $e;
        }

        return true;
    }

    /**
     * Link import resources
     */
    public function link(JobTrackBatchContract $importBatch): bool
    {
        DB::beginTransaction();

        try {
            $typeImporter = $this->getTypeImporter();

            $typeImporter->linkData($importBatch);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            throw $e;
        }

        return true;
    }

    /**
     * Index import resources
     */
    public function index(JobTrackBatchContract $importBatch): bool
    {
        DB::beginTransaction();

        try {
            $typeImporter = $this->getTypeImporter();

            $typeImporter->indexData($importBatch);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            throw $e;
        }

        return true;
    }

    /**
     * Started the import process
     */
    public function started(bool $preserveStartedAt = false): void
    {
        $data = [
            'state'   => self::STATE_PROCESSING,
            'summary' => [],
        ];

        if (! $preserveStartedAt) {
            $data['started_at'] = now();
        }

        $import = $this->jobTrackRepository->update($data, $this->import->id);

        $this->setImport($import);

        $this->heartbeat(force: true);

        Event::dispatch('data_transfer.imports.started', $import);
    }

    /**
     * Started the import linking process
     */
    public function linking(): void
    {
        $import = $this->jobTrackRepository->update([
            'state' => self::STATE_LINKING,
        ], $this->import->id);

        $this->setImport($import);

        Event::dispatch('data_transfer.imports.linking', $import);
    }

    /**
     * Started the import indexing process
     */
    public function indexing(): void
    {
        $import = $this->jobTrackRepository->update([
            'state' => self::STATE_INDEXING,
        ], $this->import->id);

        $this->setImport($import);

        Event::dispatch('data_transfer.imports.indexing', $import);
    }

    /**
     * Pause the import process
     */
    public function pause(): void
    {
        $import = $this->jobTrackRepository->update([
            'state' => self::STATE_PAUSED,
        ], $this->import->id);

        $this->setImport($import);

        Event::dispatch('data_transfer.imports.paused', $import);
    }

    /**
     * Resume a paused import by restoring the processing state
     * and re-dispatching pending batches.
     */
    public function resume(): void
    {
        $import = $this->jobTrackRepository->update([
            'state' => self::STATE_PROCESSING,
        ], $this->import->id);

        $this->setImport($import);

        $this->getLogger()->info('Import resumed — re-dispatching pending batches.');

        $this->start();

        Event::dispatch('data_transfer.imports.resumed', $import);
    }

    /**
     * Cancel the import process
     */
    public function cancel(): void
    {
        $import = $this->jobTrackRepository->update([
            'state'        => self::STATE_CANCELLED,
            'summary'      => $this->batchSummary() ?? self::EMPTY_SUMMARY,
            'completed_at' => now(),
        ], $this->import->id);

        $this->setImport($import);

        Event::dispatch('data_transfer.imports.cancelled', $import);
    }

    /**
     * Check if import is in a state that should stop processing
     */
    public function shouldStop(): bool
    {
        $this->import->refresh();

        return in_array($this->import->state, [self::STATE_PAUSED, self::STATE_CANCELLED, self::STATE_FAILED]);
    }

    /**
     * Start the import process
     */
    public function completed(): void
    {
        $summary = $this->batchSummary();

        if ($summary) {
            $this->addWarningsToReport($this->batchWarnings());

            $this->markCompleted($summary);
        }
    }

    /**
     * Complete an import that validation left with no batches, so the tracker shows when it finished.
     */
    public function completedWithoutBatches(): void
    {
        $this->markCompleted(self::EMPTY_SUMMARY);
    }

    /**
     * Mark the import completed with the given summary and announce it.
     *
     * @param  array{created: int|numeric-string, updated: int|numeric-string, deleted: int|numeric-string}  $summary
     */
    protected function markCompleted(array $summary): void
    {
        $import = $this->jobTrackRepository->update([
            'state'        => self::STATE_COMPLETED,
            'summary'      => $summary,
            'completed_at' => now(),
        ], $this->import->id);

        $this->setImport($import);

        Event::dispatch('data_transfer.imports.completed', $import);

        $this->getLogger()->info(trans('data_transfer::app.job.completed'));
    }

    /**
     * Created, updated and deleted totals summed across the import's batches, optionally
     * only those in the given state, null when no batch matches.
     *
     * @return array{created: numeric-string, updated: numeric-string, deleted: numeric-string}|null
     */
    protected function batchSummary(?string $state = null): ?array
    {
        $grammar = DB::rawQueryGrammar();

        return $this->jobTrackBatchRepository
            ->select(
                DB::raw("SUM(CAST({$grammar->jsonExtract('summary', 'created')} as DECIMAL)) AS created"),
                DB::raw("SUM(CAST({$grammar->jsonExtract('summary', 'updated')} as DECIMAL)) AS updated"),
                DB::raw("SUM(CAST({$grammar->jsonExtract('summary', 'deleted')} as DECIMAL)) AS deleted"),
            )
            ->where('job_track_id', $this->import->id)
            ->when($state !== null, fn (Builder $query): Builder => $query->where('state', $state))
            ->groupBy('job_track_id')
            ->first()
            ?->toArray();
    }

    /**
     * Warnings the import's batches raised while saving.
     *
     * @return array<int, array{sku: string, channel: string, locale: string, message: string}>
     */
    protected function batchWarnings(): array
    {
        return $this->jobTrackBatchRepository
            ->where('job_track_id', $this->import->id)
            ->get(['summary'])
            ->flatMap(fn (JobTrackBatchContract $batch): array => $batch->summary['warnings'] ?? [])
            ->all();
    }

    /**
     * Add warnings to the error column of the report.
     *
     * @param  array<int, array{sku: string, channel: string, locale: string, message: string}>  $warnings
     */
    protected function addWarningsToReport(array $warnings): void
    {
        if ($warnings === []) {
            return;
        }

        $path = $this->import->error_file_path;

        $spreadsheet = $path
            ? $this->readReport($path)
            : $this->buildReport($this->getSource(), []);

        $sheet = $spreadsheet->getActiveSheet();

        $rows = $sheet->toArray(null, false, false);

        $header = array_shift($rows);

        $positions = [];

        foreach (['sku', 'channel', 'locale'] as $name) {
            if (($position = array_search($name, $header, true)) !== false) {
                $positions[$name] = $position;
            }
        }

        $column = count($header);

        $messages = [];

        foreach ($warnings as $warning) {
            $key = implode('|', array_map(fn (string $name): string => $warning[$name], array_keys($positions)));

            $messages[$key][$warning['message']] = $warning['message'];
        }

        foreach ($rows as $index => $row) {
            $key = implode('|', array_map(fn (int $position): string => (string) $row[$position], $positions));

            if (isset($messages[$key])) {
                $this->writeReportCell($sheet, $column, $index + 2, implode('|', array_filter(
                    [(string) $row[$column - 1], ...array_values($messages[$key])],
                    is_filled_value(...)
                )));
            }
        }

        $this->import = $this->jobTrackRepository->update([
            'error_file_path' => $this->saveReport($spreadsheet, $path),
        ], $this->import->id);
    }

    /**
     * Load a saved report with every cell as text.
     */
    protected function readReport(string $path): Spreadsheet
    {
        $type = ucfirst(pathinfo($path, PATHINFO_EXTENSION));

        $reader = IOFactory::createReader($type);

        if ($reader instanceof CsvReader) {
            $reader->setDelimiter($this->import->field_separator);
        }

        $binder = Cell::getValueBinder();

        Cell::setValueBinder(new StringValueBinder);

        try {
            return $reader->load(Storage::disk('private')->path($path));
        } finally {
            Cell::setValueBinder($binder);
        }
    }

    /**
     * Returns import stats
     */
    public function stats(string $state): array
    {
        $total = $this->import->batches()->count();
        $completed = $this->import->batches()->where('state', $state)->count();

        $progress = $total
            ? round($completed / $total * 100)
            : 0;

        return [
            'batches' => [
                'total'     => $total,
                'completed' => $completed,
                'remaining' => $total - $completed,
            ],
            'progress' => $progress,
            'summary'  => $this->batchSummary($state) ?? self::EMPTY_SUMMARY,
        ];
    }

    /**
     * Return all error grouped by error code
     */
    public function getFormattedErrors(): array
    {
        $errors = [];

        foreach ($this->errorHelper->getAllErrorsGroupedByCode() as $groupedErrors) {
            foreach ($groupedErrors as $errorMessage => $rowNumbers) {
                $errors[] = empty($rowNumbers) ? $errorMessage : 'Row(s) '.implode(', ', $rowNumbers).': '.$errorMessage;
            }
        }

        return $errors;
    }

    /**
     * Uploads error report and save the path to the database
     */
    public function uploadErrorReport(): ?string
    {
        /**
         * Return null if there are no errors
         */
        if ($this->errorHelper->getErrorsCount() === 0) {
            return null;
        }

        /**
         * Return null if there are no invalid rows
         */
        if ($this->errorHelper->getInvalidRowsCount() === 0) {
            return null;
        }

        return $this->saveReport($this->buildReport(
            $this->getTypeImporter()->getSource(),
            $this->errorHelper->getAllErrors()
        ));
    }

    /**
     * The source rows with a column holding each row's errors.
     */
    protected function buildReport(AbstractSource $source, array $errors): Spreadsheet
    {
        $source->rewind();

        $spreadsheet = new Spreadsheet;

        $sheet = $spreadsheet->getActiveSheet();

        /**
         * Add headers with extra error column
         */
        $this->writeReportRow($sheet, 1, array_merge($source->getColumnNames(), [
            'error',
        ]));

        $rowNumber = 2;

        while ($source->valid()) {
            try {
                $rowData = $source->current();
            } catch (\InvalidArgumentException) {
                $source->next();

                continue;
            }

            $rowErrors = $errors[$source->getCurrentRowNumber()] ?? [];

            if (! empty($rowErrors)) {
                $rowErrors = Arr::pluck($rowErrors, 'message');
            }

            $rowData[] = implode('|', $rowErrors);

            $this->writeReportRow($sheet, $rowNumber++, $rowData);

            $source->next();
        }

        return $spreadsheet;
    }

    /**
     * Write a row of uploaded values to the report.
     *
     * @param  array<int|string, mixed>  $values
     */
    protected function writeReportRow(Worksheet $sheet, int $row, array $values): void
    {
        foreach (array_values($values) as $index => $value) {
            $this->writeReportCell($sheet, $index + 1, $row, $value);
        }
    }

    /**
     * Write a report cell so that text is never run as a formula.
     */
    protected function writeReportCell(Worksheet $sheet, int $column, int $row, mixed $value): void
    {
        if (! is_string($value)) {
            $sheet->setCellValue([$column, $row], $value);

            return;
        }

        /** A CSV file has no cell types, so the text itself has to be escaped. */
        if ($this->reportFileType() === 'csv' && ! is_numeric($value)) {
            $value = EscapeFormulaOperators::escapeValue($value);
        }

        $sheet->setCellValueExplicit([$column, $row], $value, DataType::TYPE_STRING);

        if (str_starts_with($value, '=')) {
            $sheet->getStyle([$column, $row])->setQuotePrefix(true);
        }
    }

    /**
     * The report keeps the format of the imported file.
     */
    protected function reportFileType(): string
    {
        return $this->import?->file_path ? pathinfo($this->import->file_path, PATHINFO_EXTENSION) : 'xlsx';
    }

    /**
     * Write a report in the format of the imported file and return its path.
     */
    protected function saveReport(Spreadsheet $spreadsheet, ?string $path = null): string
    {
        $fileType = $this->reportFileType();

        switch ($fileType) {
            case 'csv':
                $writer = new Csv($spreadsheet);

                $writer->setDelimiter($this->import->field_separator);

                break;

            case 'xls':
                $writer = new Xls($spreadsheet);

                break;

            case 'xlsx':
                $writer = new Xlsx($spreadsheet);

                break;

            default:
                throw new \InvalidArgumentException("Unsupported file type: $fileType");
        }
        $errorFilePath = $path ?? 'imports/'.time().'-error-report.'.$fileType;

        Storage::disk('private')->makeDirectory('imports');
        $writer->save(Storage::disk('private')->path($errorFilePath));

        return $errorFilePath;
    }

    /**
     * Validates source file and returns validation result
     */
    public function getTypeImporter(): AbstractImporter
    {
        if (! $this->typeImporter) {
            $entityType = $this->pinnedEntityType();
            $importerConfig = config('importers.'.$entityType);

            if (! is_array($importerConfig) || ! isset($importerConfig['importer'])) {
                throw new \UnexpectedValueException(sprintf(
                    'Importer configuration not found for entity type [%s].',
                    $entityType
                ));
            }

            $this->typeImporter = app()->make($importerConfig['importer'])
                ->setImport($this->import)
                ->setLogger($this->getLogger())
                ->setErrorHelper($this->errorHelper);
        }

        return $this->typeImporter;
    }

    /**
     * Returns number of checked rows.
     */
    public function getProcessedRowsCount(): int
    {
        return $this->getTypeImporter()->getProcessedRowsCount();
    }

    /**
     * Is linking resource required for the import operation
     */
    public function isLinkingRequired(): bool
    {
        return $this->getTypeImporter()->isLinkingRequired();
    }

    /**
     * Is indexing resource required for the import operation
     */
    public function isIndexingRequired(): bool
    {
        return $this->getTypeImporter()->isIndexingRequired();
    }

    /**
     * Entity type captured when the job was created, so editing the profile cannot swap the importer between validation and start.
     */
    protected function pinnedEntityType(): string
    {
        return $this->resolveEntityType((string) ($this->import->meta['entity_type'] ?? $this->import->jobInstance->entity_type));
    }

    /**
     * Resolve legacy entity types to the current config keys.
     */
    protected function resolveEntityType(string $entityType): string
    {
        return match ($entityType) {
            'product'  => 'products',
            'category' => 'categories',
            'currency' => 'currencies',
            'role'     => 'roles',
            'user'     => 'users',
            default    => $entityType,
        };
    }
}
