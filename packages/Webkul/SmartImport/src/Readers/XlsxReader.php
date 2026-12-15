<?php

namespace Webkul\SmartImport\Readers;

use Illuminate\Support\Facades\Cache;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Exception as PhpSpreadsheetException;
use Webkul\SmartImport\Contracts\TableReader;
use Webkul\SmartImport\Exceptions\UnreadableFileException;

class XlsxReader implements TableReader
{
    use NormalisesCells;

    protected const string FITS = 'fits';

    protected const string TOO_LARGE = 'too_large';

    protected const string CORRUPT = 'corrupt';

    protected string $path = '';

    protected ?Reader $reader = null;

    /**
     * @var list<Sheet>|null
     */
    protected ?array $sheets = null;

    /**
     * Cells the opened file may still have read, however often and from whichever sheets.
     */
    protected int $budget = 0;

    /**
     * Use the workbook guard and number formats when streaming worksheet cells.
     */
    public function __construct(
        protected WorkbookGuard $guard,
        protected CellFormats $formats,
    ) {}

    /**
     * Close the workbook.
     */
    public function __destruct()
    {
        $this->reader?->close();
    }

    /**
     * Whether this reader handles the given file extension.
     */
    public static function supports(string $extension): bool
    {
        return $extension === 'xlsx';
    }

    /**
     * Open the file at the given absolute path.
     */
    public function open(string $path): static
    {
        throw_unless(is_file($path), UnreadableFileException::corrupt());

        $verdict = $this->verdict($path);

        throw_if($verdict === self::TOO_LARGE, UnreadableFileException::tooMuchData());

        throw_if($verdict === self::CORRUPT, UnreadableFileException::corrupt());

        $this->reader?->close();

        $this->path = $path;
        $this->reader = null;
        $this->sheets = null;
        $this->budget = (int) config('smart_import.limits.stream_cells');

        return $this;
    }

    /**
     * What the guards make of a file, measured once: the slices of one run open the same unchanged file again and again.
     */
    protected function verdict(string $path): string
    {
        $key = 'smart_import.workbook.'.hash('sha256', implode('|', [
            $path,
            filesize($path),
            filemtime($path),
            config('smart_import.limits.workbook_kilobytes'),
            config('smart_import.limits.merged_ranges'),
            config('smart_import.limits.sheets'),
        ]));

        return Cache::remember($key, now()->addDay(), fn (): string => match (true) {
            ! $this->guard->isArchive($path) => self::CORRUPT,
            ! $this->guard->fits($path)      => self::TOO_LARGE,
            ! $this->guard->isSafe($path)    => self::CORRUPT,
            default                          => self::FITS,
        });
    }

    /**
     * Names of the tables the file holds, in file order.
     */
    public function sheets(): array
    {
        $names = [];

        foreach ($this->visibleSheets() as $sheet) {
            $names[] = $sheet->getName();
        }

        return $names;
    }

    /**
     * Values of vertically merged cells repeat on every row they cover. A row is charged to the budget of the
     * file before any work is done on it, and a sheet declaring more rows than a workbook can hold is refused.
     */
    public function rows(string $sheet): iterable
    {
        foreach ($this->visibleSheets() as $candidate) {
            if ($candidate->getName() !== $sheet) {
                continue;
            }

            $maxRows = (int) config('smart_import.limits.stream_rows');
            $maxColumns = (int) config('smart_import.limits.columns');
            $merges = $this->verticalMerges($candidate->getMergeCells(), $maxColumns);
            $open = [];
            $formats = $this->formats->rows($this->path, $sheet);
            $number = 0;

            foreach ($candidate->getRowIterator() as $row) {
                $number++;

                throw_if($number > $maxRows, UnreadableFileException::tooLarge('rows', $maxRows));
                throw_if(count($row->getCells()) > $maxColumns, UnreadableFileException::tooLarge('file-columns', $maxColumns));

                $this->budget -= max(1, count($row->getCells()));

                throw_if($this->budget < 0, UnreadableFileException::tooMuchData());

                [$cells, $problems, $numbers] = $this->normaliseRow(array_values($row->getCells()), $merges[$number] ?? [], $open, $number, $this->formatsOf($formats, $number));

                unset($merges[$number]);

                $raw = new RawRow($number, $cells, $problems, $numbers);

                if ($raw->filledCount() > 0) {
                    yield $raw;
                }
            }

            return;
        }
    }

    /**
     * @param  \Generator<int, array<int, string>>  $formats
     * @return array<int, string>
     */
    protected function formatsOf(\Generator $formats, int $number): array
    {
        while ($formats->valid() && $formats->key() < $number) {
            $formats->next();
        }

        return $formats->valid() && $formats->key() === $number ? $formats->current() : [];
    }

    /**
     * The workbook is opened and its sheets listed once for the file, since listing them goes through every sheet.
     *
     * @return list<Sheet>
     */
    protected function visibleSheets(): array
    {
        if ($this->sheets !== null) {
            return $this->sheets;
        }

        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $options->SHOULD_LOAD_MERGE_CELLS = true;

        $reader = new Reader($options);
        $sheets = [];

        try {
            $reader->open($this->path);

            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->isVisible()) {
                    $sheets[] = $sheet;
                }
            }
        } catch (OpenSpoutException) {
            $reader->close();

            throw UnreadableFileException::corrupt();
        }

        $this->reader = $reader;

        return $this->sheets = $sheets;
    }

    /**
     * Last row of every merged range spanning several rows, by its first row and its column, so a row
     * only meets the ranges that start on it or are still open.
     *
     * @param  list<string>  $ranges
     * @return array<int, array<int, int>>
     */
    protected function verticalMerges(array $ranges, int $maxColumns): array
    {
        $merges = [];

        foreach ($ranges as $range) {
            try {
                [[$column, $from], [, $to]] = Coordinate::rangeBoundaries($range);
            } catch (PhpSpreadsheetException) {
                continue;
            }

            if ($to > $from && $column <= $maxColumns) {
                $merges[(int) $from][(int) $column - 1] = (int) $to;
            }
        }

        return $merges;
    }

    /**
     * @param  list<Cell>  $cells
     * @param  array<int, int>  $starting  Last row of the merged ranges starting on this row, by column
     * @param  array<int, array{to: int, value: string|null}>  $open  Merged ranges of earlier rows still open, by column
     * @param  array<int, string>  $formats
     * @return array{0: list<string|null>, 1: array<int, string>, 2: list<int>}
     */
    protected function normaliseRow(array $cells, array $starting, array &$open, int $number, array $formats): array
    {
        $values = [];
        $problems = [];
        $numbers = [];

        foreach ($cells as $index => $cell) {
            $value = match (true) {
                $cell instanceof ErrorCell   => null,
                $cell instanceof FormulaCell => $cell->getComputedValue(),
                default                      => $cell->getValue(),
            };

            [$values[$index], $problem] = $this->normaliseValue(
                $value,
                $cell instanceof ErrorCell,
                $cell instanceof FormulaCell,
            );

            if ((is_int($value) || is_float($value)) && ! isset($formats[$index])) {
                $numbers[] = $index;
            }

            if (isset($formats[$index]) && (is_int($value) || is_float($value))) {
                $values[$index] = $this->applyFormat($value, $formats[$index], $values[$index]);
            }

            if ($problem !== null) {
                $problems[$index] = $problem;
            }
        }

        foreach ($open as $column => $merge) {
            if ($number > $merge['to']) {
                unset($open[$column]);

                continue;
            }

            $values = array_pad($values, $column + 1, null);
            $values[$column] = $merge['value'];
        }

        foreach ($starting as $column => $to) {
            $open[$column] = ['to' => $to, 'value' => $values[$column] ?? null];
        }

        return [$values, $problems, $numbers];
    }
}
