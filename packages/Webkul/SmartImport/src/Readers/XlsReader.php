<?php

namespace Webkul\SmartImport\Readers;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as PhpSpreadsheetException;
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

    /**
     * Shared strings the library keeps for the memory of one cell.
     */
    protected const int STRINGS_PER_CELL = 4;

    protected ?Spreadsheet $workbook = null;

    /**
     * Whether this reader handles the given file extension.
     */
    public static function supports(string $extension): bool
    {
        return $extension === 'xls';
    }

    /**
     * Open the file at the given absolute path.
     */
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

        $workbook = $reader->load($path);

        if (! $this->fits($workbook)) {
            $workbook->disconnectWorksheets();

            throw UnreadableFileException::tooMuchData();
        }

        $this->workbook = $workbook;

        return $this;
    }

    /**
     * Whether the loaded sheets span no more rows, columns and cells than may be walked. Walking a sheet makes
     * a cell of every position up to its last row and column, which row and column settings move as well as
     * cells do, so the span is taken from the sheets themselves and not from what the file reports.
     */
    protected function fits(Spreadsheet $workbook): bool
    {
        $maxRows = (int) config('smart_import.limits.xls_rows');
        $maxColumns = (int) config('smart_import.limits.columns');
        $cells = 0;

        foreach ($workbook->getAllSheets() as $sheet) {
            $rows = $sheet->getHighestRow();
            $columns = Coordinate::columnIndexFromString($sheet->getHighestColumn());

            if ($rows > $maxRows || $columns > $maxColumns) {
                return false;
            }

            $cells += $rows * $columns;
        }

        return $cells <= (int) config('smart_import.limits.memory_cells');
    }

    /**
     * Refuse a file before the library opens it, by the records it will make something of. It keeps a style
     * object for every font, number format and cell format record, a sheet for every sheet record and a string
     * for every shared string, so those are counted first, then the records of each sheet where it says they start.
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

        $styles = (int) config('smart_import.limits.xls_styles');
        $left = (int) config('smart_import.limits.memory_cells');
        $length = strlen($records);
        $sheets = [];

        for ($position = 0; $position + 4 <= $length; $position += 4 + $size) {
            ['code' => $code, 'size' => $size] = unpack('vcode/vsize', $records, $position);

            throw_if($code === Xls::XLS_TYPE_FILEPASS, UnreadableFileException::corrupt());
            throw_if(in_array($code, self::STYLE_RECORDS, true) && --$styles < 0, UnreadableFileException::tooMuchData());

            if ($code === Xls::XLS_TYPE_SHEET && $position + 8 <= $length) {
                $sheets[] = unpack('V', $records, $position + 4)[1];
            } elseif ($code === Xls::XLS_TYPE_SST && $position + 12 <= $length) {
                $left -= intdiv(min(unpack('V', $records, $position + 8)[1], $length), self::STRINGS_PER_CELL);
            }
        }

        throw_if(count($sheets) > (int) config('smart_import.limits.sheets'), UnreadableFileException::tooMuchData());

        foreach ($sheets as $position) {
            for ($depth = 0; $left >= 0 && $position + 4 <= $length; $position += 4 + $size) {
                ['code' => $code, 'size' => $size] = unpack('vcode/vsize', $records, $position);

                $left -= $this->cellsOf($code, $size, substr($records, $position + 4, min($size, 4)).substr($records, $position + 2 + $size, 2));

                $depth += $code === Xls::XLS_TYPE_BOF ? 1 : 0;

                if ($code === Xls::XLS_TYPE_EOF && --$depth <= 0) {
                    break;
                }
            }
        }

        throw_if($left < 0, UnreadableFileException::tooMuchData());
    }

    /**
     * What a record of a sheet costs in cells. Every record costs one, so a file cannot have its records
     * read without end; a record packing a run of cells, columns or merged ranges costs as many as it packs,
     * by its length or by the columns it names, whichever is more.
     *
     * @param  string  $ends  The first four bytes of the record and its last two
     */
    protected function cellsOf(int $code, int $size, string $ends): int
    {
        $ends = str_pad($ends, 6, "\0");

        return max(1, match ($code) {
            Xls::XLS_TYPE_MULRK       => max(intdiv($size - 6, 6), unpack('v', $ends, 4)[1] - unpack('v', $ends, 2)[1] + 1),
            Xls::XLS_TYPE_MULBLANK    => intdiv($size - 6, 2),
            Xls::XLS_TYPE_MERGEDCELLS => intdiv($size - 2, 8),
            Xls::XLS_TYPE_COLINFO     => unpack('v', $ends, 2)[1] - unpack('v', $ends)[1] + 1,
            default                   => 1,
        });
    }

    protected function reader(): BaseReader
    {
        return new Xls;
    }

    /**
     * Names of the tables the file holds, in file order.
     */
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
        $merges = $worksheet === null ? [] : $this->verticalMerges($worksheet);
        $open = [];

        foreach ($worksheet?->getRowIterator() ?? [] as $number => $row) {
            $cells = [];
            $problems = [];
            $numbers = [];

            foreach ($merges[$number] ?? [] as $column => $to) {
                $open[$column] = [$number, $to];
            }

            foreach ($row->getCellIterator() as $cell) {
                [$from, $to] = $open[$cell->getColumn()] ?? [$number, $number];

                $origin = $from < $number && $number <= $to ? $worksheet->getCell($cell->getColumn().$from) : $cell;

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
     * Last row of every merged range spanning several rows, by its first row and the letter of its first
     * column, whose top cell supplies the value. A row then only meets the ranges covering it, instead of
     * every cell being held against every range.
     *
     * @return array<int, array<string, int>>
     */
    protected function verticalMerges(Worksheet $worksheet): array
    {
        $merges = [];

        foreach ($worksheet->getMergeCells() as $range) {
            try {
                [[$column, $from], [, $to]] = Coordinate::rangeBoundaries($range);
            } catch (PhpSpreadsheetException) {
                continue;
            }

            if ($to > $from) {
                $merges[(int) $from][Coordinate::stringFromColumnIndex($column)] = (int) $to;
            }
        }

        return $merges;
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

        [$text, $problem] = $this->normaliseValue(
            is_object($value) && ! $value instanceof \DateTimeInterface ? (string) $value : $value,
            $cell->getDataType() === DataType::TYPE_ERROR,
            $isFormula,
        );

        $rule = is_int($value) || is_float($value) ? CellFormats::rule($cell->getStyle()->getNumberFormat()->getFormatCode()) : null;

        return $rule === null ? [$text, $problem] : [$this->applyFormat($value, $rule, $text), $problem];
    }
}
