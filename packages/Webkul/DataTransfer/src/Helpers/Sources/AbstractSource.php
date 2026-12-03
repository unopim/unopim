<?php

namespace Webkul\DataTransfer\Helpers\Sources;

use Illuminate\Support\Facades\Storage;
use Webkul\DataTransfer\Helpers\Importers\AbstractImporter;

abstract class AbstractSource
{
    /**
     * Resolve a source path on the private disk, refusing one that no longer exists.
     *
     * A profile stores a relative path, so the file it points at can disappear
     * between runs. Opening it unchecked lets PHP raise a warning carrying the
     * resolved absolute path, which then reaches whoever ran the job.
     *
     * @throws \LogicException when the file is missing or unreadable
     */
    protected static function resolveReadablePath(string $filePath): string
    {
        $path = Storage::disk('private')->path($filePath);

        if (! is_file($path) || ! is_readable($path)) {
            throw new \LogicException(trans('data_transfer::app.validation.errors.file-missing'));
        }

        return $path;
    }

    /**
     * Column names
     */
    protected array $columnNames = [];

    /**
     * Quantity of columns
     */
    protected int $totalColumns = 0;

    /**
     * Current row
     */
    protected array $currentRowData = [];

    /**
     * Current row number
     */
    protected int $currentRowNumber = -1;

    /**
     * Flag to indicate that wrong quote was found
     */
    protected bool $foundWrongQuoteFlag = false;

    /**
     * Consecutive rows without an identifier read ahead before the rest of the
     * file is treated as trailing content and ignored.
     */
    public const TRAILING_ROWS_LOOKAHEAD = 1000;

    /**
     * Position of the identifier column, or null when rows are not checked for one.
     */
    protected ?int $identifierIndex = null;

    /**
     * Rows read ahead while looking past a run of rows without an identifier.
     */
    protected array $pendingRows = [];

    /**
     * First row of the trailing run that was ignored, or null when none was.
     */
    protected ?int $ignoredTrailingRowsFrom = null;

    /**
     * Called once per row read, so a long pass can report it is still alive.
     */
    protected ?\Closure $progressCallback = null;

    /**
     * Read next line from source
     */
    abstract protected function getNextRow(): array|bool;

    /**
     * Ignore trailing rows that carry no value in the given column.
     *
     * Spreadsheet tools write every row a filled-down column reaches, so a file with a
     * few thousand records can hold a million rows that only repeat one stray value.
     */
    public function setIdentifierColumn(?string $column): static
    {
        $index = $column === null ? false : array_search($column, $this->columnNames, true);

        $this->identifierIndex = $index === false ? null : $index;

        return $this;
    }

    /**
     * Column rows are checked against for an identifier, or null when they are not.
     */
    public function getIdentifierColumn(): ?string
    {
        return $this->identifierIndex === null ? null : $this->columnNames[$this->identifierIndex];
    }

    /**
     * Register a callback invoked for every row read.
     */
    public function setProgressCallback(?\Closure $callback): static
    {
        $this->progressCallback = $callback;

        return $this;
    }

    /**
     * Sheet row from which trailing rows without an identifier were ignored, if any.
     */
    public function getIgnoredTrailingRowsFrom(): ?int
    {
        return $this->ignoredTrailingRowsFrom;
    }

    /**
     * Next row to hand out, skipping a trailing run of rows without an identifier.
     */
    protected function nextDataRow(): array|false
    {
        if ($this->pendingRows !== []) {
            return array_shift($this->pendingRows);
        }

        $row = $this->readRow();

        if ($row === false || ! $this->lacksIdentifier($row)) {
            return $row;
        }

        $run = [$row];

        while (count($run) <= static::TRAILING_ROWS_LOOKAHEAD) {
            $next = $this->readRow();

            if ($next === false) {
                break;
            }

            $run[] = $next;

            if (! $this->lacksIdentifier($next)) {
                $this->pendingRows = $run;

                return array_shift($this->pendingRows);
            }
        }

        $this->ignoredTrailingRowsFrom = $this->currentRowNumber;

        return false;
    }

    protected function readRow(): array|false
    {
        $row = $this->getNextRow();

        return $row === false || $row === [] ? false : $row;
    }

    protected function lacksIdentifier(array $row): bool
    {
        return $this->identifierIndex !== null
            && ! is_filled_value($row[$this->identifierIndex] ?? null);
    }

    protected function resetLookahead(): void
    {
        $this->pendingRows = [];

        $this->ignoredTrailingRowsFrom = null;
    }

    /**
     * Return the key of the current row
     */
    public function getCurrentRowNumber(): int
    {
        return $this->currentRowNumber;
    }

    /**
     * Checks if current position is valid
     */
    public function valid(): bool
    {
        return $this->currentRowNumber !== -1;
    }

    /**
     * Read next line from source
     */
    public function current(): array
    {
        $row = $this->currentRowData;

        if (count($row) !== $this->totalColumns) {
            throw_if($this->foundWrongQuoteFlag, \InvalidArgumentException::class, AbstractImporter::ERROR_CODE_WRONG_QUOTES);
            throw new \InvalidArgumentException(AbstractImporter::ERROR_CODE_COLUMNS_NUMBER);
        }

        return array_combine($this->columnNames, $row);
    }

    /**
     * Read next line from source
     */
    public function next(): void
    {
        $this->currentRowNumber++;

        if ($this->progressCallback instanceof \Closure) {
            ($this->progressCallback)();
        }

        $row = $this->nextDataRow();

        if ($row === false) {
            $this->currentRowData = [];

            $this->currentRowNumber = -1;
        } else {
            $this->currentRowData = $row;
        }
    }

    /**
     * Rewind the iterator to the first row
     */
    public function rewind(): void
    {
        $this->resetLookahead();

        $this->currentRowNumber = 0;

        $this->currentRowData = [];

        $this->getNextRow();

        $this->next();
    }

    /**
     * Column names getter.
     */
    public function getColumnNames(): array
    {
        return $this->columnNames;
    }

    /**
     * Return total number of columns.
     */
    public function getTotalColumns(): int
    {
        return $this->totalColumns;
    }
}
