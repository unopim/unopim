<?php

namespace Webkul\SmartImport\Readers;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\BaseReader;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Shared\OLERead;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Webkul\SmartImport\Contracts\TableReader;
use Webkul\SmartImport\Exceptions\UnreadableFileException;

/**
 * Legacy binary workbooks cannot be streamed, so the whole file is held in memory; OpenDocument sheets share this path.
 */
class XlsReader implements TableReader
{
    use NormalisesCells;

    /**
     * Font, cell format and number format records of a binary workbook.
     */
    protected const array STYLE_RECORDS = [Xls::XLS_TYPE_FONT, Xls::XLS_TYPE_XF, Xls::XLS_TYPE_FORMAT];

    protected ?Spreadsheet $workbook = null;

    public static function supports(string $extension): bool
    {
        return $extension === 'xls';
    }

    public function open(string $path): static
    {
        throw_unless(is_file($path), UnreadableFileException::corrupt());

        $this->guard($path);

        $reader = $this->reader();

        throw_unless($reader->canRead($path), UnreadableFileException::corrupt());

        $maxRows = (int) config('smart_import.limits.xls_rows');
        $maxColumns = (int) config('smart_import.limits.columns');
        $cells = 0;

        foreach ($reader->listWorksheetInfo($path) as $info) {
            throw_if((int) $info['totalRows'] > $maxRows, UnreadableFileException::tooLarge('rows', $maxRows));
            throw_if((int) $info['totalColumns'] > $maxColumns, UnreadableFileException::tooLarge('file-columns', $maxColumns));

            $cells += (int) $info['totalRows'] * (int) $info['totalColumns'];
        }

        throw_if($cells > (int) config('smart_import.limits.memory_cells'), UnreadableFileException::tooMuchData());

        $this->workbook = $reader->load($path);

        return $this;
    }

    /**
     * Refuse a file before the library opens it. The library keeps a style object for every font, number format
     * and cell format record, whatever the cells, so those records are counted first.
     *
     * @throws UnreadableFileException
     */
    protected function guard(string $path): void
    {
        try {
            $file = new OLERead;

            $file->read($path);

            $records = (string) $file->getStream($file->wrkbook);
        } catch (\Throwable) {
            throw UnreadableFileException::corrupt();
        }

        $left = (int) config('smart_import.limits.xls_styles');
        $length = strlen($records);

        for ($position = 0; $position + 4 <= $length; $position += 4 + $size) {
            ['code' => $code, 'size' => $size] = unpack('vcode/vsize', $records, $position);

            throw_if(in_array($code, self::STYLE_RECORDS, true) && --$left < 0, UnreadableFileException::tooMuchData());
        }
    }

    protected function reader(): BaseReader
    {
        return new Xls;
    }

    public function sheets(): array
    {
        return array_values(array_map(
            fn (Worksheet $sheet): string => $sheet->getTitle(),
            array_filter(
                $this->workbook->getAllSheets(),
                fn (Worksheet $sheet): bool => $sheet->getSheetState() === Worksheet::SHEETSTATE_VISIBLE,
            ),
        ));
    }

    /**
     * Values of vertically merged cells repeat on every row they cover.
     */
    public function rows(string $sheet): iterable
    {
        $worksheet = $this->workbook->getSheetByName($sheet);

        foreach ($worksheet?->getRowIterator() ?? [] as $number => $row) {
            $cells = [];
            $problems = [];
            $numbers = [];

            foreach ($row->getCellIterator() as $cell) {
                $origin = $this->mergeOrigin($cell, $worksheet);

                [$cells[], $problem] = $this->readCell($origin);

                if ($problem !== null) {
                    $problems[array_key_last($cells)] = $problem;
                }

                if ($this->isNumber($origin)) {
                    $numbers[] = (int) array_key_last($cells);
                }
            }

            $raw = new RawRow($number, $cells, $problems, $numbers);

            if ($raw->filledCount() > 0) {
                yield $raw;
            }
        }
    }

    /**
     * The cell supplying the value: the top of a merged range when in its first column.
     */
    protected function mergeOrigin(Cell $cell, Worksheet $worksheet): Cell
    {
        $range = $cell->getMergeRange();

        if (! $range) {
            return $cell;
        }

        $start = explode(':', $range)[0];

        return rtrim($start, '0123456789') === $cell->getColumn() ? $worksheet->getCell($start) : $cell;
    }

    protected function isNumber(Cell $cell): bool
    {
        $value = $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();

        return (is_int($value) || is_float($value)) && ! Date::isDateTime($cell);
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    protected function readCell(Cell $cell): array
    {
        $isFormula = $cell->getDataType() === DataType::TYPE_FORMULA;

        $value = $isFormula ? $cell->getOldCalculatedValue() : $cell->getValue();

        if (is_numeric($value) && ! is_string($value) && Date::isDateTime($cell)) {
            $value = Date::excelToDateTimeObject($value);
        }

        return $this->normaliseValue(
            is_object($value) && ! $value instanceof \DateTimeInterface ? (string) $value : $value,
            $cell->getDataType() === DataType::TYPE_ERROR,
            $isFormula,
        );
    }
}
