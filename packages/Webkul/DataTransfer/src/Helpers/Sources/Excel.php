<?php

namespace Webkul\DataTransfer\Helpers\Sources;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Reader\XLSX\RowIterator;
use OpenSpout\Reader\XLSX\Sheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class Excel extends AbstractSource
{
    /**
     * Worksheet used when the file cannot be streamed (xls, ods, or a mislabelled xlsx).
     */
    protected mixed $reader;

    /**
     * Streaming reader for xlsx files.
     */
    protected ?XlsxReader $streamReader = null;

    /**
     * Row iterator of the streamed worksheet.
     */
    protected ?RowIterator $streamRows = null;

    /**
     * Sheet row the worksheet fallback reads next.
     */
    protected int $readRowNumber = 1;

    /**
     * Current row number
     */
    protected int $currentRowNumber = 1;

    /**
     * Create a new helper instance.
     *
     * Xlsx files are streamed row by row so memory stays flat whatever the sheet size;
     * other formats are loaded through PhpSpreadsheet.
     */
    public function __construct(string $filePath)
    {
        $path = self::resolveReadablePath($filePath);

        try {
            if (! $this->openStream($path)) {
                $this->openWorksheet($path);
            }

            $headerRow = $this->getNextRow();

            if ($headerRow === false || $headerRow === []) {
                throw new \LogicException(trans('data_transfer::app.validation.errors.file-empty'));
            }

            $this->columnNames = $headerRow;

            if ($this->streamRows instanceof RowIterator) {
                $this->totalColumns = count($headerRow);
            }
        } catch (\LogicException $e) {
            throw $e;
        } catch (\Exception) {
            throw new \LogicException("Unable to open file: '{$filePath}'");
        }
    }

    /**
     * Release the streamed file handle.
     */
    public function __destruct()
    {
        $this->streamReader?->close();
    }

    /**
     * Read next line from the sheet
     */
    protected function getNextRow(): array|bool
    {
        $rowData = $this->streamRows instanceof RowIterator
            ? $this->readStreamedRow()
            : $this->readWorksheetRow();

        if ($rowData === false || array_filter($rowData, is_filled_value(...)) === []) {
            return false;
        }

        return $rowData;
    }

    /**
     * Rewind the iterator to the first row
     */
    public function rewind(): void
    {
        $this->resetLookahead();

        if ($this->streamRows instanceof RowIterator) {
            $this->streamRows->rewind();

            $this->streamRows->next();
        } else {
            $this->readRowNumber = 2;
        }

        $this->currentRowNumber = 1;

        $this->next();
    }

    /**
     * Open an xlsx file for streaming on its active sheet, or report that it cannot be.
     */
    protected function openStream(string $path): bool
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'xlsx') {
            return false;
        }

        $options = new XlsxOptions;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;

        $reader = new XlsxReader($options);

        try {
            $reader->open($path);

            $selected = null;

            foreach ($reader->getSheetIterator() as $sheet) {
                $selected ??= $sheet;

                if ($sheet->isActive()) {
                    $selected = $sheet;

                    break;
                }
            }

            if (! $selected instanceof Sheet) {
                $reader->close();

                return false;
            }

            $this->streamRows = $selected->getRowIterator();
            $this->streamRows->rewind();
        } catch (\Throwable) {
            $reader->close();

            $this->streamRows = null;

            return false;
        }

        $this->streamReader = $reader;

        return true;
    }

    /**
     * Load the whole workbook through PhpSpreadsheet.
     */
    protected function openWorksheet(string $path): void
    {
        $this->reader = IOFactory::load($path)->getActiveSheet();

        $this->totalColumns = Coordinate::columnIndexFromString($this->reader->getHighestColumn());
    }

    /**
     * Read the next streamed row, padded or cut to the header width.
     */
    protected function readStreamedRow(): array|false
    {
        if (! $this->streamRows->valid()) {
            return false;
        }

        $values = array_map($this->cellValue(...), $this->streamRows->current()->getCells());

        $this->streamRows->next();

        if ($this->totalColumns === 0) {
            return $values;
        }

        return array_pad(array_slice($values, 0, $this->totalColumns), $this->totalColumns, null);
    }

    /**
     * Read the next row from the loaded worksheet.
     */
    protected function readWorksheetRow(): array
    {
        $rowData = [];

        for ($column = 1; $column <= $this->totalColumns; $column++) {
            $cellValue = $this->reader->getCellByColumnAndRow($column, $this->readRowNumber)->getValue();
            $rowData[] = $cellValue !== null ? (string) $cellValue : null;
        }

        $this->readRowNumber++;

        return $rowData;
    }

    /**
     * Convert a streamed cell to the string PhpSpreadsheet's getValue() produced, so
     * switching readers changes no imported value: dates stay Excel serials and
     * formulas keep their source text.
     */
    protected function cellValue(Cell $cell): ?string
    {
        $value = $cell->getValue();

        return match (true) {
            $value === null                      => null,
            $value instanceof \DateTimeInterface => (string) ExcelDate::PHPToExcel($value),
            $value instanceof \DateInterval      => (string) (new \DateTimeImmutable('@0')->add($value)->getTimestamp() / 86400),
            default                              => (string) $value,
        };
    }
}
