<?php

namespace Webkul\DataTransfer\Helpers\Importers;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Psr\Log\LoggerInterface;
use Webkul\DataTransfer\Contracts\JobTrack as ImportJobTrackContract;
use Webkul\DataTransfer\Contracts\JobTrackBatch;
use Webkul\DataTransfer\Contracts\JobTrackBatch as ImportJobBatchContract;
use Webkul\DataTransfer\Helpers\Error;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Helpers\Sources\AbstractSource;
use Webkul\DataTransfer\Jobs\Import\Completed as CompletedJob;
use Webkul\DataTransfer\Jobs\Import\ImportBatch as ImportBatchJob;
use Webkul\DataTransfer\Jobs\Import\IndexBatch as IndexBatchJob;
use Webkul\DataTransfer\Jobs\Import\Indexing as IndexingJob;
use Webkul\DataTransfer\Jobs\Import\LinkBatch as LinkBatchJob;
use Webkul\DataTransfer\Jobs\Import\Linking as LinkingJob;
use Webkul\DataTransfer\Repositories\JobTrackBatchRepository as ImportJobBatchRepository;
use Webkul\User\Contracts\Admin;
use Webkul\User\Services\RoleAccessGuard;

abstract class AbstractImporter
{
    public const ERROR_NOT_UNIQUE_VALUE = 'not_unique_value';

    protected ?UniqueValueIndex $fileUniqueValues = null;

    /**
     * Error code for system exception.
     */
    public const ERROR_CODE_SYSTEM_EXCEPTION = 'system_exception';

    /**
     * Error code for column not found.
     */
    public const ERROR_CODE_COLUMN_NOT_FOUND = 'column_not_found';

    /**
     * Error code for column empty header.
     */
    public const ERROR_CODE_COLUMN_EMPTY_HEADER = 'column_empty_header';

    /**
     * Error code for column name invalid.
     */
    public const ERROR_CODE_COLUMN_NAME_INVALID = 'column_name_invalid';

    /**
     * Error code for invalid attribute.
     */
    public const ERROR_CODE_INVALID_ATTRIBUTE = 'invalid_attribute_name';

    /**
     * Error code for wrong quotes.
     */
    public const ERROR_CODE_WRONG_QUOTES = 'wrong_quotes';

    /**
     * Error code for wrong columns number.
     */
    public const ERROR_CODE_COLUMNS_NUMBER = 'wrong_columns_number';

    /**
     * Error code for a boolean column holding an unrecognised value.
     */
    public const ERROR_CODE_INVALID_BOOLEAN = 'invalid_boolean';

    /**
     * Error message templates.
     */
    protected array $errorMessages = [
        self::ERROR_CODE_SYSTEM_EXCEPTION    => 'data_transfer::app.validation.errors.system',
        self::ERROR_CODE_COLUMN_NOT_FOUND    => 'data_transfer::app.validation.errors.column-not-found',
        self::ERROR_CODE_COLUMN_EMPTY_HEADER => 'data_transfer::app.validation.errors.column-empty-headers',
        self::ERROR_CODE_COLUMN_NAME_INVALID => 'data_transfer::app.validation.errors.column-name-invalid',
        self::ERROR_CODE_INVALID_ATTRIBUTE   => 'data_transfer::app.validation.errors.invalid-attribute',
        self::ERROR_CODE_WRONG_QUOTES        => 'data_transfer::app.validation.errors.wrong-quotes',
        self::ERROR_CODE_COLUMNS_NUMBER      => 'data_transfer::app.validation.errors.column-numbers',
    ];

    public const BATCH_SIZE = 100;

    /**
     * Larger batch size for high-volume imports
     */
    public const LARGE_BATCH_SIZE = 1000;

    /**
     * Is linking required
     */
    protected bool $linkingRequired = false;

    /**
     * Is indexing required
     */
    protected bool $indexingRequired = false;

    /**
     * Error helper instance.
     *
     * @var Error
     */
    protected $errorHelper;

    /**
     * Import instance.
     */
    protected ImportJobTrackContract $import;

    /**
     * Admins whose access the import is checked against, false until resolved.
     *
     * @var list<Admin|null>|false
     */
    protected array|false $importActors = false;

    /**
     * Source instance.
     *
     * @var AbstractSource
     */
    protected $source;

    /**
     * Valid column names
     */
    protected array $validColumnNames = [];

    /**
     * Array of numbers of validated rows as keys and boolean TRUE as values
     */
    protected array $validatedRows = [];

    /**
     * Number of rows processed by validation
     */
    protected int $processedRowsCount = 0;

    /**
     * Number of created items
     */
    protected int $createdItemsCount = 0;

    /**
     * Number of updated items
     */
    protected int $updatedItemsCount = 0;

    /**
     * Number of deleted items
     */
    protected int $deletedItemsCount = 0;

    /**
     * For job specific log file
     */
    protected $jobLogger;

    /**
     * The name of the queue the job should be sent to.
     *
     * @var string|null
     */
    public $queue;

    /**
     * Reserve file values only for rows that passed every other validation.
     */
    protected function claimUniqueFields(array $fields, string $owner, int $rowNumber): void
    {
        if ($fields === [] || $this->errorHelper->isRowInvalid($rowNumber)) {
            return;
        }

        foreach (($this->fileUniqueValues ??= new UniqueValueIndex)->claimRow($fields, $owner) as $code) {
            $this->skipRow($rowNumber, static::ERROR_NOT_UNIQUE_VALUE, $code, trans($this->messages[static::ERROR_NOT_UNIQUE_VALUE], ['code' => $code]));
        }
    }

    /**
     * Create a new helper instance.
     */
    public function __construct(protected ImportJobBatchRepository $importBatchRepository) {}

    /**
     * Validate data row
     */
    abstract public function validateRow(array $rowData, int $rowNumber): bool;

    /**
     * Import data rows
     */
    abstract public function importBatch(ImportJobBatchContract $importBatchContract): bool;

    /**
     * Initialize Product error messages
     */
    protected function initErrorMessages(): void
    {
        foreach ($this->errorMessages as $errorCode => $message) {
            $this->errorHelper->addErrorMessage($errorCode, trans($message));
        }
    }

    /**
     * Import instance.
     */
    public function setImport(ImportJobTrackContract $import): self
    {
        $this->fileUniqueValues = null;
        $this->import = $import;

        return $this;
    }

    /**
     * Source instance.
     *
     * @param  AbstractSource  $source
     */
    public function setSource($source)
    {
        $this->source = $source;

        if ($source instanceof AbstractSource) {
            $source->setRequiredColumns($this->requiredColumns());
        }

        return $this;
    }

    /**
     * Columns a record fills; trailing rows that leave all of them empty are ignored.
     *
     * @return list<string>
     */
    protected function requiredColumns(): array
    {
        return $this->permanentAttributes ?? [];
    }

    /**
     * Import instance.
     *
     * @param  Error  $errorHelper
     */
    public function setErrorHelper($errorHelper): self
    {
        $this->errorHelper = $errorHelper;

        $this->initErrorMessages();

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
        return $this->jobLogger;
    }

    /**
     * Source instance.
     *
     * @return AbstractSource
     */
    public function getSource()
    {
        return $this->source;
    }

    /**
     * Retrieve valid column names
     */
    public function getValidColumnNames(): array
    {
        return $this->validColumnNames;
    }

    /**
     * Validate data.
     */
    public function validateData(): void
    {
        Event::dispatch('data_transfer.imports.validate.before', $this->import);

        $errors = [];

        $absentColumns = array_diff($this->permanentAttributes, $this->getSource()->getColumnNames());

        if ($absentColumns !== []) {
            $errors[self::ERROR_CODE_COLUMN_NOT_FOUND] = $absentColumns;
        }

        $columnNames = $this->getSource()->getColumnNames();

        // Trim trailing empty columns — XLSX readers often report thousands of blank
        // trailing columns when a file has been opened in Excel.
        while (! empty($columnNames) && in_array(trim((string) end($columnNames)), ['', '0'], true)) {
            array_pop($columnNames);
        }

        foreach ($columnNames as $columnNumber => $columnName) {
            if (in_array(trim((string) $columnName), ['', '0'], true)) {
                $errors[self::ERROR_CODE_COLUMN_EMPTY_HEADER][] = $columnNumber + 1;
            } elseif (! in_array($columnName, $this->getValidColumnNames())) {
                $errors[self::ERROR_CODE_INVALID_ATTRIBUTE][] = $columnName;
            }
        }

        /**
         * Add Columns Errors
         */
        foreach ($errors as $errorCode => $error) {
            $this->addErrors($errorCode, $error);
        }

        if (! $this->errorHelper->getErrorsCount()) {
            $this->saveValidatedBatches();
        }

        Event::dispatch('data_transfer.imports.validate.after', $this->import);
    }

    /**
     * Get the effective batch size for this import.
     * Uses config value if set, otherwise falls back to BATCH_SIZE constant.
     */
    protected function getEffectiveBatchSize(): int
    {
        return (int) (config('import.batch_size', self::BATCH_SIZE));
    }

    /**
     * Save validated batches
     */
    protected function saveValidatedBatches(): self
    {
        $source = $this->getSource();

        $batchRows = [];

        $source->rewind();

        $batchSize = $this->getEffectiveBatchSize();

        /**
         * Clean previous saved batches
         */
        $this->importBatchRepository->deleteWhere([
            'job_track_id' => $this->import->id,
        ]);

        while (
            $source->valid()
            || count($batchRows)
        ) {
            if (
                count($batchRows) === $batchSize
                || ! $source->valid()
            ) {
                $this->importBatchRepository->create([
                    'job_track_id' => $this->import->id,
                    'data'         => $batchRows,
                ]);

                $batchRows = [];
            }

            if ($source->valid()) {
                $rowData = $source->current();

                if ($this->validateRow($rowData, $source->getCurrentRowNumber())) {
                    $batchRows[] = $this->prepareRowForDb($rowData);
                }

                $this->processedRowsCount++;

                $source->next();
            }
        }

        return $this;
    }

    /**
     * Start the import process
     */
    public function importData(?ImportJobBatchContract $importBatch = null): bool
    {
        if ($importBatch instanceof JobTrackBatch) {
            $this->importBatch($importBatch);

            return true;
        }

        $typeBatches = [];

        $this->import->batches()->chunk(100, function ($batches) use (&$typeBatches): void {
            foreach ($batches as $batch) {
                if ($batch->state === Import::STATE_PENDING) {
                    $typeBatches['import'][] = new ImportBatchJob($batch, $this->import->id);
                }

                if ($this->shouldLinkBatch($batch) && in_array($batch->state, [Import::STATE_PENDING, Import::STATE_PROCESSED])) {
                    $typeBatches['link'][] = new LinkBatchJob($batch, $this->import->id);
                }

                if ($this->isIndexingRequired() && in_array($batch->state, [Import::STATE_PENDING, Import::STATE_PROCESSED, Import::STATE_LINKED])) {
                    $typeBatches['index'][] = new IndexBatchJob($batch, $this->import->id);
                }
            }
        });

        $chain = [];

        if (isset($typeBatches['import']) && $typeBatches['import'] !== []) {
            $chain[] = Bus::batch($typeBatches['import']);
        }

        if (isset($typeBatches['link']) && $typeBatches['link'] !== []) {
            $chain[] = new LinkingJob($this->import);

            $chain[] = Bus::batch($typeBatches['link']);
        }

        if (isset($typeBatches['index']) && $typeBatches['index'] !== []) {
            $chain[] = new IndexingJob($this->import);

            $chain[] = Bus::batch($typeBatches['index']);
        }

        $chain[] = new CompletedJob($this->import, $this->import->id);

        $queueName = $this->getQueue();

        if ($queueName) {
            Bus::chain($chain)->onQueue($queueName)->dispatch();
        } else {
            Bus::chain($chain)->dispatch();
        }

        return true;
    }

    /**
     * Get the queue name for the worker.
     */
    protected function getQueue(): ?string
    {
        return $this->queue;
    }

    /**
     * Link resource data.
     *
     * An importer that requires linking provides its own linkBatch(); it is not declared here
     * so the existing implementations in extensions keep their signatures.
     */
    public function linkData(ImportJobBatchContract $importBatch): bool
    {
        if (method_exists($this, 'linkBatch')) {
            $this->linkBatch($importBatch);
        } elseif ($this->isLinkingRequired()) {
            throw new \LogicException(static::class.' requires linking but defines no linkBatch().');
        }

        return true;
    }

    /**
     * Index resource data.
     *
     * An importer that requires indexing provides its own indexBatch(); it is not declared here
     * so the existing implementations in extensions keep their signatures.
     */
    public function indexData(ImportJobBatchContract $importBatch): bool
    {
        if (method_exists($this, 'indexBatch')) {
            $this->indexBatch($importBatch);
        } elseif ($this->isIndexingRequired()) {
            throw new \LogicException(static::class.' requires indexing but defines no indexBatch().');
        }

        return true;
    }

    /**
     * Skip the row for each boolean column holding a value that is not recognised as true or false
     */
    protected function skipRowWithInvalidBooleans(array $rowData, int $rowNumber, array $columns): bool
    {
        $hasInvalidBoolean = false;

        foreach ($columns as $column) {
            if (! isset($rowData[$column]) || $rowData[$column] === '') {
                continue;
            }

            if (filter_var($rowData[$column], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== null) {
                continue;
            }

            $message = trans('data_transfer::app.validation.errors.invalid-boolean', [
                'column' => $column,
                'value'  => $rowData[$column],
            ]);

            $this->skipRow($rowNumber, self::ERROR_CODE_INVALID_BOOLEAN, $column, str_replace('%', '%%', $message));

            $hasInvalidBoolean = true;
        }

        return $hasInvalidBoolean;
    }

    /**
     * Add errors to error aggregator
     */
    protected function addErrors(string $code, mixed $errors): void
    {
        $this->errorHelper->addError(
            $code,
            null,
            implode('", "', $errors)
        );
    }

    /**
     * Add row as skipped
     */
    protected function skipRow(?int $rowNumber, string $errorCode, ?string $columnName = null, ?string $errorMessage = null): self
    {
        $this->errorHelper->addError(
            $errorCode,
            $rowNumber,
            $columnName,
            $errorMessage
        );

        $this->errorHelper->addRowToSkip($rowNumber);

        return $this;
    }

    /**
     * Prepare row data to save into the database
     */
    protected function prepareRowForDb(array $rowData): array
    {
        return array_map(fn ($value) => $value === '' ? null : $value, $rowData);
    }

    /**
     * Returns number of checked rows
     */
    public function getProcessedRowsCount(): int
    {
        return $this->processedRowsCount;
    }

    /**
     * Returns number of created items count
     */
    public function getCreatedItemsCount(): int
    {
        return $this->createdItemsCount;
    }

    /**
     * Returns number of updated items count
     */
    public function getUpdatedItemsCount(): int
    {
        return $this->updatedItemsCount;
    }

    /**
     * Returns number of deleted items count
     */
    public function getDeletedItemsCount(): int
    {
        return $this->deletedItemsCount;
    }

    /**
     * Whether the batch contains work for the post-import linking stage.
     */
    protected function shouldLinkBatch(ImportJobBatchContract $batch): bool
    {
        return $this->isLinkingRequired();
    }

    /**
     * Is linking resource required for the import operation
     */
    public function isLinkingRequired(): bool
    {
        if ($this->import->action == Import::ACTION_DELETE) {
            return false;
        }

        return $this->linkingRequired;
    }

    /**
     * Is indexing resource required for the import operation
     */
    public function isIndexingRequired(): bool
    {
        if ($this->import->action == Import::ACTION_DELETE) {
            return false;
        }

        return $this->indexingRequired;
    }

    /**
     * The admin running the job, then the admins who last saved the profile and uploaded its file as recorded when the job started.
     *
     * A profile saved before these were recorded has no editor or uploader and is checked against its runner alone; a recorded admin who
     * no longer exists resolves to null, which holds no permissions.
     *
     * @return list<Admin|null>
     */
    protected function importActors(): array
    {
        if ($this->importActors === false) {
            $guard = resolve(RoleAccessGuard::class);

            $this->importActors = [$guard->actor($this->import->user_id)];

            foreach (['updated_by', 'file_uploaded_by'] as $key) {
                if (($adminId = $this->import->meta[$key] ?? null) !== null) {
                    $this->importActors[] = $guard->actor((int) $adminId);
                }
            }
        }

        return $this->importActors;
    }

    /**
     * Drop the cached import admins so the next access check reads their current roles.
     */
    protected function forgetImportActors(): void
    {
        $this->importActors = false;
    }

    /**
     * First access error the check reports for any admin the import acts for.
     *
     * @param  callable(?Admin): ?string  $check
     */
    protected function importAccessError(callable $check): ?string
    {
        foreach ($this->importActors() as $admin) {
            if (($error = $check($admin)) !== null) {
                return $error;
            }
        }

        return null;
    }

    /**
     * Reject the row unless the admin running the job and the admin who uploaded its file both hold the permission.
     */
    protected function holdsImportPermission(string $permission, int $rowNumber, string $errorCode, string $columnName): bool
    {
        $error = $this->importPermissionError($permission);

        if ($error) {
            $this->skipRow($rowNumber, $errorCode, $columnName, trans($error));

            return false;
        }

        return true;
    }

    /**
     * Translation key explaining why the admin running the job or the admin who uploaded its file lacks the permission, or null when both hold it.
     */
    protected function importPermissionError(string $permission): ?string
    {
        $guard = resolve(RoleAccessGuard::class);

        return $this->importAccessError(fn ($admin): ?string => $guard->permissionError($admin, $permission));
    }
}
