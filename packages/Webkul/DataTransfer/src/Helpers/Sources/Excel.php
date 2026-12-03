<?php

namespace Webkul\DataTransfer\Helpers\Sources;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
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
     * Widest sheet Excel can produce (column XFD).
     */
    public const MAX_COLUMNS = 16384;

    /**
     * Bytes of a worksheet scanned at a time when checking its declared geometry.
     */
    protected const GEOMETRY_SCAN_CHUNK = 1048576;

    /**
     * A row spans attribute ending past column 16384.
     */
    protected const OVERSIZED_SPAN = '/\bspans="[^"]*?(?<!\d)(?:\d{6,}|[2-9]\d{4}|1[7-9]\d{3}|16[4-9]\d{2}|1639\d|1638[5-9])(?!\d)/';

    /**
     * A cell reference whose column lies past XFD.
     */
    protected const OVERSIZED_REFERENCE = '/\b(?:r|ref)="[^"]*?(?<![A-Z])(?:[A-Z]{4,}|X(?:F[E-Z]|[G-Z][A-Z])|[YZ][A-Z]{2})\d/i';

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
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'xlsx' || ! $this->hasExcelGeometry($path)) {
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
     * Whether every worksheet stays within the columns Excel allows.
     *
     * The streaming reader sizes each row from the sheet's spans and cell references, so a
     * crafted file declaring millions of columns would exhaust memory with a fatal error
     * that no catch can contain. Such files take the PhpSpreadsheet path instead.
     */
    protected function hasExcelGeometry(string $path): bool
    {
        $zip = new \ZipArchive;

        if ($zip->open($path) !== true) {
            return false;
        }

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);

                if ($name === false || ! preg_match('#^xl/worksheets/[^/]+\.xml$#i', $name)) {
                    continue;
                }

                $stream = $zip->getStream($name);

                if ($stream === false) {
                    return false;
                }

                try {
                    if (! $this->streamHasExcelGeometry($stream)) {
                        return false;
                    }
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }

        return true;
    }

    /**
     * Scan a worksheet stream for spans or cell references beyond the last Excel column.
     *
     * @param  resource  $stream
     */
    protected function streamHasExcelGeometry($stream): bool
    {
        $carry = '';

        while (! feof($stream)) {
            $chunk = fread($stream, static::GEOMETRY_SCAN_CHUNK);

            if ($chunk === false) {
                return false;
            }

            $text = $carry.$chunk;

            if (preg_match(static::OVERSIZED_SPAN, $text) || preg_match(static::OVERSIZED_REFERENCE, $text)) {
                return false;
            }

            $carry = substr($text, -256);
        }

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
            $cell instanceof EmptyCell,
            $value === null                      => null,
            $value instanceof \DateTimeInterface => (string) ExcelDate::PHPToExcel($value),
            $value instanceof \DateInterval      => (string) (new \DateTimeImmutable('@0')->add($value)->getTimestamp() / 86400),
            default                              => (string) $value,
        };
    }
}
